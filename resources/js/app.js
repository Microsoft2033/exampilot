import Alpine from '@alpinejs/csp';

window.Alpine = Alpine;

Alpine.start();

document.querySelectorAll('[data-subject-picker]').forEach((picker) => {
    const examSelect = picker.querySelector('[data-subject-exam]');
    const subjectSearch = picker.querySelector('[data-subject-search]');
    const subjectSelect = picker.querySelector('[data-subject-select]');
    const emptyMessage = picker.querySelector('[data-subject-empty]');
    if (!subjectSearch || !subjectSelect) return;

    const subjectOptions = Array.from(subjectSelect.options).filter((option) => option.value !== '');
    const filterSubjects = () => {
        const query = subjectSearch.value.trim().toLocaleLowerCase();
        const examType = examSelect?.value || '';
        let visibleCount = 0;

        subjectOptions.forEach((option) => {
            const searchText = `${option.dataset.search || ''} ${option.textContent || ''}`.toLocaleLowerCase();
            const supportedExams = (option.dataset.examTypes || '').split(',').filter(Boolean);
            const matchesExam = !examType || supportedExams.length === 0 || supportedExams.includes(examType);
            const matchesQuery = !query || searchText.includes(query);
            option.hidden = !matchesExam || !matchesQuery;
            if (!option.hidden) visibleCount += 1;
        });

        if (subjectSelect.selectedOptions[0]?.hidden) subjectSelect.value = '';
        if (emptyMessage) emptyMessage.hidden = visibleCount > 0;
    };

    subjectSearch.addEventListener('input', filterSubjects);
    examSelect?.addEventListener('change', () => {
        filterSubjects();
        if (!subjectSelect.value) {
            subjectSearch.value = '';
            filterSubjects();
        }
    });
    filterSubjects();
});

const initializeFeedbackPopups = () => {
    document.querySelectorAll('[data-feedback-dialog]').forEach((dialog) => {
        if (typeof dialog.showModal === 'function') {
            if (dialog.open) dialog.close();
            dialog.showModal();
        }

        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
    });
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeFeedbackPopups, { once: true });
} else {
    initializeFeedbackPopups();
}

if ('serviceWorker' in navigator && window.isSecureContext) {
    navigator.serviceWorker.register('/service-worker.js').catch((error) => {
        console.error('ExamPilot service worker registration failed.', error);
    });
}

const updatePwaConnectionStatus = () => {
    document.querySelectorAll('[data-pwa-offline-notice]').forEach((notice) => {
        notice.hidden = navigator.onLine;
    });
};

window.addEventListener('online', updatePwaConnectionStatus);
window.addEventListener('offline', updatePwaConnectionStatus);
updatePwaConnectionStatus();

const offlineStore = window.ExamPilotOfflineStore;
const offlineOwnerKey = 'exampilot_offline_owner_id';
const currentUserId = document.body.dataset.pwaUserId;
if (offlineStore && currentUserId) {
    let canTrackOfflineOwner = true;
    try {
        window.sessionStorage.removeItem(offlineOwnerKey);
    } catch (error) {
        canTrackOfflineOwner = false;
        console.error('ExamPilot could not lock offline practice while checking the account.', error);
        document.querySelectorAll('[data-pwa-offline-notice]').forEach((notice) => {
            notice.textContent = 'Offline practice is locked because this browser could not verify the active account.';
            notice.hidden = false;
        });
    }

    if (canTrackOfflineOwner) {
        offlineStore.removeOtherOwners(currentUserId).then(() => {
            window.sessionStorage.setItem(offlineOwnerKey, currentUserId);
        }).catch((error) => {
            try {
                window.sessionStorage.removeItem(offlineOwnerKey);
            } catch (lockError) {
                console.error('ExamPilot could not lock offline practice after an account check failed.', lockError);
            }
            console.error('ExamPilot could not clear offline practice from another account.', error);
            document.querySelectorAll('[data-pwa-offline-notice]').forEach((notice) => {
                notice.textContent = 'Offline practice from another account could not be cleared. Close other ExamPilot tabs and reload before using offline practice.';
                notice.hidden = false;
            });
        });
    }
} else if (offlineStore) {
    try {
        window.sessionStorage.removeItem(offlineOwnerKey);
    } catch (error) {
        console.error('ExamPilot could not lock offline practice after sign-out.', error);
    }
}

document.querySelectorAll('[data-offline-pack-download]').forEach((button) => {
    button.addEventListener('click', async () => {
        const status = document.querySelector('[data-offline-pack-status]');
        button.disabled = true;
        status.textContent = 'Checking offline-use rights and saving this practice set…';
        try {
            const response = await fetch(button.dataset.packUrl, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            const pack = await response.json();
            if (!response.ok) {
                const message = Object.values(pack.errors || {}).flat()[0] || 'This practice set could not be saved for offline use.';
                throw new Error(message);
            }
            pack.answers = {};
            pack.state = 'ready';
            await offlineStore.save(pack);
            status.textContent = 'Saved on this device. Open saved offline practice to continue without a connection.';
        } catch (error) {
            status.textContent = error.message || 'The offline practice set could not be saved.';
        } finally {
            button.disabled = false;
        }
    });
});

document.querySelectorAll('form[data-pwa-clear-offline]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        if (form.dataset.pwaAllowLogout === 'true') return;
        event.preventDefault();
        if (form.dataset.pwaClearInProgress === 'true') return;

        form.dataset.pwaClearInProgress = 'true';
        const submitButtons = [...form.querySelectorAll('button[type="submit"], input[type="submit"]')];
        const submitter = event.submitter;
        submitButtons.forEach((button) => { button.disabled = true; });

        try {
            if (!offlineStore) throw new Error('Offline storage is unavailable.');
            await offlineStore.clear();
            window.sessionStorage.removeItem(offlineOwnerKey);
            delete form.dataset.pwaClearInProgress;
            form.dataset.pwaAllowLogout = 'true';
            submitButtons.forEach((button) => { button.disabled = false; });
            if (submitter) form.requestSubmit(submitter);
            else form.requestSubmit();
        } catch (error) {
            console.error('ExamPilot could not clear offline practice before sign-out.', error);
            window.alert(`You were not signed out because saved offline practice could not be securely cleared. ${error.message} Close other ExamPilot tabs and try again.`);
            delete form.dataset.pwaAllowLogout;
            delete form.dataset.pwaClearInProgress;
            submitButtons.forEach((button) => { button.disabled = false; });
        }
    });
});

document.querySelectorAll('[data-ai-feedback-form]').forEach((form) => {
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const status = form.querySelector('.ai-feedback-status');
        const button = form.querySelector('button[type="submit"]');
        button.disabled = true;
        status.textContent = 'Sending…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            const result = await response.json();
            if (!response.ok) throw new Error(result.message || 'Feedback could not be sent.');
            status.textContent = result.message;
            form.querySelectorAll('select, button').forEach((control) => { control.disabled = true; });
        } catch (error) {
            status.textContent = error.message || 'Feedback could not be sent. Please try again.';
            button.disabled = false;
        }
    });
});

const quizInbox = document.querySelector('[data-quiz-inbox]');
if (quizInbox) {
    const invitationList = quizInbox.querySelector('[data-quiz-invitations]');
    const permissionButton = document.querySelector('[data-enable-quiz-notifications]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content;
    let seenNotifications = new Set();
    try { seenNotifications = new Set(JSON.parse(window.sessionStorage.getItem('seenQuizNotifications') || '[]')); } catch (_) { /* Ignore invalid local session data. */ }
    const responseUrl = (id) => quizInbox.dataset.responseUrl.replace('__QUIZ__', encodeURIComponent(id));

    const answerInvitation = async (invitation, response, card) => {
        const form = new FormData();
        form.set('response', response);
        const result = await fetch(responseUrl(invitation.quiz), {
            method: 'POST', body: form,
            headers: { 'X-CSRF-TOKEN': csrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
        });
        if (!result.ok) {
            card.querySelector('.quiz-invitation-actions').textContent = 'This challenge is no longer available.';
            return;
        }
        if (response === 'join') window.location.href = `/quizzes/${encodeURIComponent(invitation.quiz)}`;
        else card.remove();
    };

    const renderInvitations = (invitations) => {
        const activeIds = new Set(invitations.map((item) => item.quiz));
        invitationList.querySelectorAll('[data-quiz-invitation]').forEach((card) => {
            if (!activeIds.has(card.dataset.quizInvitation)) card.remove();
        });
        invitations.forEach((invitation) => {
            let card = invitationList.querySelector(`[data-quiz-invitation="${CSS.escape(invitation.quiz)}"]`);
            if (!card) {
                card = document.createElement('article');
                card.className = 'quiz-invitation-card';
                card.dataset.quizInvitation = invitation.quiz;
                const title = document.createElement('strong');
                title.textContent = `${invitation.host} invited you to a quiz`;
                const description = document.createElement('p');
                description.textContent = `${invitation.topic} · ${invitation.count} questions`;
                const actions = document.createElement('div');
                actions.className = 'quiz-invitation-actions';
                [['join', 'Join quiz'], ['reject', 'Reject']].forEach(([value, label]) => {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.textContent = label;
                    button.className = value === 'join' ? 'primary-button' : 'admin-outline-button';
                    button.addEventListener('click', () => answerInvitation(invitation, value, card));
                    actions.append(button);
                });
                card.append(title, description, actions);
                invitationList.prepend(card);
            }

            if ('Notification' in window && Notification.permission === 'granted' && !seenNotifications.has(invitation.quiz)) {
                seenNotifications.add(invitation.quiz);
                try { window.sessionStorage.setItem('seenQuizNotifications', JSON.stringify([...seenNotifications])); } catch (_) { /* Notifications still work without session storage. */ }
                try {
                    const notice = new Notification('New ExamPilot quiz challenge', {
                        body: `${invitation.host} invited you to: ${invitation.topic}`,
                        tag: `quiz-${invitation.quiz}`,
                    });
                    notice.onclick = () => { window.focus(); window.location.href = `/quizzes/${encodeURIComponent(invitation.quiz)}`; };
                } catch (_) { /* The in-app invitation remains available. */ }
            }
        });
        quizInbox.hidden = invitations.length === 0;
    };

    const pollInvitations = async () => {
        try {
            const response = await fetch(quizInbox.dataset.invitationsUrl, { headers: { Accept: 'application/json' } });
            if (!response.ok) return;
            const payload = await response.json();
            renderInvitations(payload.invitations || []);
        } catch (_) { /* Try again at the next polling interval. */ }
    };

    const sendPresence = async () => {
        try {
            await fetch(quizInbox.dataset.presenceUrl, {
                method: 'POST', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
        } catch (_) { /* Presence expires naturally if the student goes offline. */ }
    };

    if (permissionButton) {
        permissionButton.addEventListener('click', async () => {
            if (!('Notification' in window)) {
                permissionButton.textContent = 'Desktop alerts are not supported';
                return;
            }
            const permission = await Notification.requestPermission();
            permissionButton.textContent = permission === 'granted' ? 'Desktop alerts enabled' : 'Allow alerts in browser settings';
            pollInvitations();
        });
        if (!('Notification' in window)) permissionButton.hidden = true;
        else if (Notification.permission === 'granted') permissionButton.textContent = 'Desktop alerts enabled';
    }

    sendPresence();
    pollInvitations();
    window.setInterval(sendPresence, 45000);
    window.setInterval(pollInvitations, 20000);
}

document.querySelectorAll('[data-ai-voice-controls]').forEach((controls) => {
    const player = window.speechSynthesis;
    const supported = Boolean(player && window.SpeechSynthesisUtterance);
    const answer = controls.closest('.ai-tutor-answer')?.querySelector('.ai-tutor-answer-text');
    const status = controls.querySelector('.ai-voice-status');
    const voiceSelect = controls.querySelector('[data-ai-voice-select]');
    const rateInput = controls.querySelector('[data-ai-voice-rate]');
    const rateValue = controls.querySelector('[data-ai-voice-rate-value]');
    const buttons = Object.fromEntries([...controls.querySelectorAll('[data-ai-voice-action]')]
        .map((button) => [button.dataset.aiVoiceAction, button]));
    let chunks = [];
    let currentChunk = 0;
    let playbackGeneration = 0;

    const setButtons = ({ playing = false, paused = false } = {}) => {
        buttons.play.disabled = !supported;
        buttons.pause.disabled = !supported || !playing || paused;
        buttons.resume.disabled = !supported || !paused;
        buttons.stop.disabled = !supported || (!playing && !paused);
    };

    if (!supported) {
        status.textContent = 'Voice playback is not supported by this browser. Try a recent version of Chrome, Edge, or Safari.';
        setButtons();
        return;
    }

    const populateVoices = () => {
        const voices = player.getVoices().filter((voice) => /^en(?:-|$)/i.test(voice.lang));
        const selected = voiceSelect.value;
        voiceSelect.replaceChildren(new Option('Nigerian English if available', 'auto'));
        voices.forEach((voice) => {
            voiceSelect.add(new Option(`${voice.name} (${voice.lang})`, voice.voiceURI));
        });
        if ([...voiceSelect.options].some((option) => option.value === selected)) voiceSelect.value = selected;
    };
    populateVoices();
    player.addEventListener?.('voiceschanged', populateVoices);
    voiceSelect.addEventListener('change', () => {
        if (chunks.length) {
            playbackGeneration += 1;
            player.cancel();
            status.textContent = 'Voice changed. Press Read answer aloud to restart.';
            chunks = [];
            currentChunk = 0;
            setButtons();
        }
    });
    rateInput.addEventListener('input', () => {
        rateValue.value = `${Number(rateInput.value).toFixed(1).replace(/\.0$/, '')}×`;
        rateValue.textContent = rateValue.value;
    });

    const prepareSpeechText = (text) => {
        let speechText = text
            .replace(/\r\n?/g, '\n')
            .replace(/\n+/g, '. ')
            .replace(/([.!?])(?:\s*[.!?])+/g, '$1')
            .replace(/^\s{0,3}#{1,6}\s*/gm, '')
            .replace(/^\s*(?:[-*_]){3,}\s*$/gm, '')
            .replace(/\$\$([\s\S]*?)\$\$/g, '$1')
            .replace(/\\\[([\s\S]*?)\\\]/g, '$1')
            .replace(/\\\(([\s\S]*?)\\\)/g, '$1')
            .replace(/(\d+(?:\.\d+)?)\s*(?:\\times\b|×|\bx\b)\s*10\s*\^\s*\{?(-?\d+)\}?/gi, '$1 times ten to the power of $2')
            .replace(/\\times\b|×/g, ' multiplied by ')
            .replace(/\\cdot\b|·/g, ' multiplied by ')
            .replace(/\\div\b|÷/g, ' divided by ')
            .replace(/\\pi\b|π/g, ' pi ')
            .replace(/\\Delta\b|Δ/g, ' delta ')
            .replace(/\\sqrt\s*\{([^{}]+)\}/g, 'the square root of $1')
            .replace(/\\frac\s*\{([^{}]+)\}\s*\{([^{}]+)\}/g, '$1 divided by $2')
            .replace(/\^\s*\{?2\}?/g, ' squared')
            .replace(/\^\s*\{?3\}?/g, ' cubed')
            .replace(/\^\s*\{?([a-zA-Z0-9]+)\}?/g, ' to the power of $1')
            .replace(/[²]/g, ' squared ')
            .replace(/[³]/g, ' cubed ')
            .replace(/√\s*([a-zA-Z0-9]+)/g, 'the square root of $1')
            .replace(/\b(\d+(?:\.\d+)?)\s*km\s*\/\s*h\b/gi, (_match, value) => `${value} ${Number(value) === 1 ? 'kilometre' : 'kilometres'} per hour`)
            .replace(/\b(\d+(?:\.\d+)?)\s*m\s*\/\s*s\s*squared\b/gi, (_match, value) => `${value} ${Number(value) === 1 ? 'metre' : 'metres'} per second squared`)
            .replace(/\b(\d+(?:\.\d+)?)\s*m\s*\/\s*s\s*cubed\b/gi, (_match, value) => `${value} ${Number(value) === 1 ? 'metre' : 'metres'} per second cubed`)
            .replace(/\b(\d+(?:\.\d+)?)\s*m\s*\/\s*s\s*(?:\^\s*2|²)\b/gi, (_match, value) => `${value} ${Number(value) === 1 ? 'metre' : 'metres'} per second squared`)
            .replace(/\b(\d+(?:\.\d+)?)\s*m\s*\/\s*s\b/gi, (_match, value) => `${value} ${Number(value) === 1 ? 'metre' : 'metres'} per second`)
            .replace(/\b(\d+(?:\.\d+)?)\s*(kg|mg|g|km|cm|mm|m|ms|s|min|h|N|kN|J|kJ|W|kW|Pa|kPa|V|A|Hz)\b/g, (_match, value, unit) => {
                const units = {
                    kg: ['kilogram', 'kilograms'], mg: ['milligram', 'milligrams'], g: ['gram', 'grams'], km: ['kilometre', 'kilometres'],
                    cm: ['centimetre', 'centimetres'], mm: ['millimetre', 'millimetres'], m: ['metre', 'metres'], ms: ['millisecond', 'milliseconds'],
                    s: ['second', 'seconds'], min: ['minute', 'minutes'], h: ['hour', 'hours'], N: ['newton', 'newtons'], kN: ['kilonewton', 'kilonewtons'],
                    J: ['joule', 'joules'], kJ: ['kilojoule', 'kilojoules'], W: ['watt', 'watts'], kW: ['kilowatt', 'kilowatts'],
                    Pa: ['pascal', 'pascals'], kPa: ['kilopascal', 'kilopascals'], V: ['volt', 'volts'], A: ['ampere', 'amperes'], Hz: ['hertz', 'hertz'],
                };
                return `${value} ${units[unit] ? units[unit][Number(value) === 1 ? 0 : 1] : unit}`;
            })
            .replace(/(?<![\w])-(?=\d)/g, 'minus ')
            .replace(/−/g, ' minus ')
            .replace(/±/g, ' plus or minus ')
            .replace(/≈|≃/g, ' approximately equals ')
            .replace(/≠/g, ' is not equal to ')
            .replace(/≤/g, ' is less than or equal to ')
            .replace(/≥/g, ' is greater than or equal to ')
            .replace(/<=/g, ' is less than or equal to ')
            .replace(/>=/g, ' is greater than or equal to ')
            .replace(/!=/g, ' is not equal to ')
            .replace(/°\s*C\b/g, ' degrees Celsius')
            .replace(/°\s*F\b/g, ' degrees Fahrenheit')
            .replace(/°/g, ' degrees ')
            .replace(/∞/g, ' infinity ')
            .replace(/=/g, ' equals ')
            .replace(/\+/g, ' plus ')
            .replace(/\*/g, ' multiplied by ')
            .replace(/(?<!and)(?<=[\w)])\s*\/\s*(?=[\w(])/gi, ' divided by ')
            .replace(/%/g, ' percent')
            .replace(/\b(\d+)\.(\d+)\b/g, '$1 point $2')
            .replace(/\s+/g, ' ')
            .trim();

        return speechText;
    };

    const splitForSpeech = (text) => {
        const sentences = [];
        let sentenceStart = 0;
        for (let index = 0; index < text.length; index += 1) {
            if (!'.!?'.includes(text[index])) continue;
            if (text[index] === '.' && /\d/.test(text[index - 1] || '') && /\d/.test(text[index + 1] || '')) continue;
            let sentenceEnd = index + 1;
            while (/["'”’)}\]]/.test(text[sentenceEnd] || '')) sentenceEnd += 1;
            if (sentenceEnd < text.length && !/\s/.test(text[sentenceEnd])) continue;
            const sentence = text.slice(sentenceStart, sentenceEnd).trim();
            if (sentence) sentences.push(sentence);
            sentenceStart = sentenceEnd;
            while (/\s/.test(text[sentenceStart] || '')) sentenceStart += 1;
            index = sentenceStart - 1;
        }
        const remainder = text.slice(sentenceStart).trim();
        if (remainder) sentences.push(remainder);
        const result = [];
        let chunk = '';

        sentences.forEach((sentence) => {
            const words = sentence.trim().split(/\s+/);
            words.forEach((word) => {
                const next = chunk ? `${chunk} ${word}` : word;
                if (next.length > 220 && chunk) {
                    result.push(`${chunk},`);
                    chunk = word;
                } else {
                    chunk = next;
                }
            });
            if (chunk && /[.!?]$/.test(sentence.trim())) {
                result.push(chunk);
                chunk = '';
            }
        });
        if (chunk) result.push(chunk);

        return result;
    };

    const speakNextChunk = (generation) => {
        if (generation !== playbackGeneration) return;
        if (currentChunk >= chunks.length) {
            status.textContent = 'Finished reading the answer.';
            setButtons();
            return;
        }

        const utterance = new SpeechSynthesisUtterance(chunks[currentChunk]);
        utterance.lang = document.documentElement.lang || 'en';
        const voices = player.getVoices();
        const selectedVoice = voiceSelect.value === 'auto'
            ? voices.find((voice) => /^en-NG/i.test(voice.lang)) || voices.find((voice) => /^en/i.test(voice.lang))
            : voices.find((voice) => voice.voiceURI === voiceSelect.value);
        const englishVoice = selectedVoice || voices.find((voice) => /^en-NG/i.test(voice.lang))
            || voices.find((voice) => /^en/i.test(voice.lang));
        if (englishVoice) utterance.voice = englishVoice;
        utterance.rate = Number(rateInput.value);
        utterance.onend = () => {
            if (generation !== playbackGeneration) return;
            currentChunk += 1;
            window.setTimeout(() => speakNextChunk(generation), 120);
        };
        utterance.onerror = () => {
            if (generation !== playbackGeneration) return;
            status.textContent = 'Voice playback stopped. You can try reading the answer again.';
            chunks = [];
            setButtons();
        };
        player.speak(utterance);
    };

    buttons.play.addEventListener('click', () => {
        playbackGeneration += 1;
        const generation = playbackGeneration;
        player.cancel();
        chunks = splitForSpeech(prepareSpeechText(answer?.textContent?.trim() || ''));
        currentChunk = 0;
        if (!chunks.length) {
            status.textContent = 'There is no answer available to read.';
            setButtons();
            return;
        }
        status.textContent = 'Reading the answer aloud.';
        setButtons({ playing: true });
        speakNextChunk(generation);
    });

    buttons.pause.addEventListener('click', () => {
        player.pause();
        status.textContent = 'Reading paused.';
        setButtons({ playing: true, paused: true });
    });

    buttons.resume.addEventListener('click', () => {
        player.resume();
        status.textContent = 'Reading the answer aloud.';
        setButtons({ playing: true });
    });

    buttons.stop.addEventListener('click', () => {
        playbackGeneration += 1;
        player.cancel();
        chunks = [];
        currentChunk = 0;
        status.textContent = 'Reading stopped.';
        setButtons();
    });

    setButtons();
    if (!player.getVoices().some((voice) => /^en-NG/i.test(voice.lang))) {
        status.textContent = 'Your device has no Nigerian English voice installed. The default English voice will be used; available voices can be selected above.';
    }
});
