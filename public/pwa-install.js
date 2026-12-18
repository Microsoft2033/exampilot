(() => {
    const buttons = [...document.querySelectorAll('[data-pwa-install]')];
    const dialog = document.querySelector('[data-pwa-install-dialog]');
    if (buttons.length === 0 || !dialog) return;

    const instructions = dialog.querySelector('[data-pwa-install-instructions]');
    const steps = dialog.querySelector('[data-pwa-install-steps]');
    const retryButton = dialog.querySelector('[data-pwa-install-retry]');
    const closeButton = dialog.querySelector('[data-pwa-install-close]');
    let pendingInstallPrompt = null;

    const appIsInstalled = () => window.matchMedia('(display-mode: standalone)').matches
        || window.navigator.standalone === true;

    const setButtonVisibility = () => {
        buttons.forEach((button) => { button.hidden = appIsInstalled(); });
    };

    const platform = `${navigator.userAgent || ''} ${navigator.platform || ''}`.toLowerCase();
    const isIos = /iphone|ipad|ipod/.test(platform)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const isAndroid = /android/.test(platform);

    const showInstructions = () => {
        steps.replaceChildren();
        if (isIos) {
            instructions.textContent = 'iPhone and iPad require you to confirm installation in the browser. Open this page in Safari, then add ExamPilot from the Share menu.';
            ['Tap Share (the square with the upward arrow).', 'Choose “Add to Home Screen”.', 'Tap “Add” to finish.'].forEach((step) => {
                const item = document.createElement('li');
                item.textContent = step;
                steps.append(item);
            });
        } else if (isAndroid) {
            instructions.textContent = 'If your browser does not show its install prompt, open the browser menu and choose “Install app” or “Add to Home screen”.';
            ['Open the browser menu (⋮).', 'Choose “Install app” or “Add to Home screen”.', 'Confirm the browser prompt.'].forEach((step) => {
                const item = document.createElement('li');
                item.textContent = step;
                steps.append(item);
            });
        } else {
            instructions.textContent = 'Open your browser menu and choose “Install ExamPilot” or “Install this site as an app”. Your browser will ask you to confirm.';
            ['Open the browser menu or address-bar install icon.', 'Choose the install option.', 'Confirm the browser prompt.'].forEach((step) => {
                const item = document.createElement('li');
                item.textContent = step;
                steps.append(item);
            });
        }
        retryButton.hidden = !pendingInstallPrompt;
        if (!dialog.open) dialog.showModal();
    };

    const promptToInstall = async () => {
        if (!pendingInstallPrompt) {
            showInstructions();
            return;
        }
        const promptEvent = pendingInstallPrompt;
        pendingInstallPrompt = null;
        try {
            await promptEvent.prompt();
            const choice = await promptEvent.userChoice;
            if (choice.outcome === 'accepted') {
                buttons.forEach((button) => { button.hidden = true; });
                dialog.close();
            } else {
                showInstructions();
            }
        } catch (error) {
            console.error('ExamPilot could not open the browser install prompt.', error);
            showInstructions();
        }
    };

    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        pendingInstallPrompt = event;
        if (dialog.open) retryButton.hidden = false;
    });

    window.addEventListener('appinstalled', () => {
        pendingInstallPrompt = null;
        buttons.forEach((button) => { button.hidden = true; });
        if (dialog.open) dialog.close();
    });

    buttons.forEach((button) => button.addEventListener('click', promptToInstall));
    retryButton.addEventListener('click', promptToInstall);
    closeButton.addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
    window.matchMedia('(display-mode: standalone)').addEventListener?.('change', setButtonVisibility);
    setButtonVisibility();
})();
