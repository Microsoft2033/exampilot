(() => {
    const store = window.ExamPilotOfflineStore;
    const status = document.querySelector('[data-offline-status]');
    const list = document.querySelector('[data-offline-pack-list]');
    const workspace = document.querySelector('[data-offline-pack-workspace]');
    const ownerKey = 'exampilot_offline_owner_id';

    if (!store) {
        status.textContent = 'Saved practice is unavailable because offline storage could not be loaded.';
        return;
    }

    let activeOwnerId;
    try {
        activeOwnerId = window.sessionStorage.getItem(ownerKey);
    } catch (error) {
        status.textContent = 'Saved practice is locked because this browser could not verify the active account.';
        return;
    }

    if (!activeOwnerId) {
        status.textContent = 'Sign in to the account that saved these practice sets in this tab before opening offline practice.';
        return;
    }

    const setStatus = (message) => { status.textContent = message; };
    const button = (label, action, secondary = false) => {
        const control = document.createElement('button');
        control.type = 'button';
        control.textContent = label;
        if (secondary) control.className = 'secondary';
        control.addEventListener('click', action);
        return control;
    };

    const renderList = async () => {
        list.replaceChildren();
        workspace.hidden = true;
        const packs = (await store.list()).filter((pack) => String(pack.ownerId) === activeOwnerId);
        const validPacks = [];
        for (const pack of packs) {
            if (Date.parse(pack.expiresAt) <= Date.now()) {
                await store.remove(pack.sessionId);
            } else {
                validPacks.push(pack);
            }
        }

        if (validPacks.length === 0) {
            setStatus('No saved practice sets on this device. Save an eligible set while online first.');
            return;
        }

        setStatus(`${validPacks.length} saved practice set(s).`);
        validPacks.forEach((pack) => {
            const card = document.createElement('article');
            const heading = document.createElement('h2');
            heading.textContent = `Practice set ${pack.sessionId}`;
            const details = document.createElement('p');
            details.textContent = `${pack.questions.length} questions · Expires ${new Date(pack.expiresAt).toLocaleString()} · ${pack.state === 'pending' ? 'Waiting to sync' : 'Saved on this device'}`;
            card.append(heading, details, button('Open set', () => openPack(pack)));
            if (pack.state === 'pending') {
                card.append(button('Sync now', () => syncPack(pack)));
            }
            card.append(button('Delete pack', async () => {
                if (!window.confirm('Delete this saved practice set from this device?')) return;
                try {
                    await store.remove(pack.sessionId);
                    setStatus('Saved practice set deleted.');
                    await renderList();
                } catch (error) {
                    setStatus(error.message || 'This saved practice set could not be deleted.');
                }
            }, true));
            list.append(card);
        });
    };

    const openPack = (pack) => {
        workspace.replaceChildren();
        workspace.hidden = false;
        const heading = document.createElement('h2');
        heading.textContent = `Practice set ${pack.sessionId}`;
        workspace.append(heading);
        if (pack.state === 'pending') {
            const note = document.createElement('p');
            note.textContent = 'This set has been submitted offline. Answers are locked until synchronization finishes.';
            workspace.append(note, button('Sync now', () => syncPack(pack)));
            return;
        }

        const form = document.createElement('form');
        pack.questions.forEach((question, index) => {
            const fieldset = document.createElement('fieldset');
            const legend = document.createElement('legend');
            legend.textContent = `Question ${index + 1}`;
            const stem = document.createElement('p');
            stem.textContent = question.stem;
            fieldset.append(legend, stem);
            question.options.forEach((option) => {
                const label = document.createElement('label');
                label.className = 'option';
                const input = document.createElement('input');
                input.type = 'radio';
                input.name = `answer-${question.id}`;
                input.value = option.key;
                input.checked = pack.answers?.[String(question.id)] === option.key;
                const text = document.createElement('span');
                text.textContent = `${option.key}. ${option.text}`;
                label.append(input, text);
                fieldset.append(label);
            });
            form.append(fieldset);
        });

        const submit = document.createElement('button');
        submit.type = 'submit';
        submit.textContent = 'Save answers on this device';
        form.append(submit);
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            const answers = {};
            pack.questions.forEach((question) => {
                const selected = form.querySelector(`input[name="answer-${CSS.escape(String(question.id))}"]:checked`);
                if (selected) answers[String(question.id)] = selected.value;
            });
            pack.answers = answers;
            pack.operationId = crypto.randomUUID();
            pack.state = 'pending';
            try {
                await store.save(pack);
                setStatus('Answers saved on this device. They are not yet a verified result.');
                await renderList();
                openPack(pack);
            } catch (error) {
                setStatus(error.message || 'Device storage is unavailable or full. Your answers were not saved.');
            }
        });
        workspace.append(form);
    };

    const syncPack = async (pack) => {
        if (!navigator.onLine) {
            setStatus('Connect to the internet to sync this practice set.');
            return;
        }
        setStatus('Checking your sign-in and synchronizing answers…');
        try {
            const tokenResponse = await fetch('/offline/csrf-token', {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!tokenResponse.ok) throw new Error('Sign in to ExamPilot to synchronize this practice set.');
            const { token } = await tokenResponse.json();
            const response = await fetch(`/offline/practice-sessions/${encodeURIComponent(pack.sessionId)}/sync`, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify({ operation_id: pack.operationId, answers: pack.answers }),
            });
            const result = await response.json();
            if (!response.ok) {
                const message = Object.values(result.errors || {}).flat()[0] || 'The server could not synchronize this set. Your offline answers are still saved.';
                throw new Error(message);
            }
            await store.remove(pack.sessionId);
            const link = document.createElement('a');
            const resultUrl = new URL(result.sessionUrl, window.location.origin);
            if (resultUrl.origin !== window.location.origin) throw new Error('The server returned an invalid practice result link.');
            link.href = resultUrl.href;
            link.textContent = `View verified result: ${result.correct} / ${result.total}`;
            workspace.replaceChildren(link);
            setStatus('Answers synchronized and scored by ExamPilot.');
            await renderList();
            workspace.hidden = false;
        } catch (error) {
            setStatus(error.message || 'Synchronization failed. Your answers remain saved on this device.');
        }
    };

    window.addEventListener('online', () => setStatus('You are online. Select “Sync now” to send saved answers for server-side verification.'));

    renderList().catch((error) => {
        setStatus(error.message || 'Saved practice sets could not be loaded.');
    });
})();
