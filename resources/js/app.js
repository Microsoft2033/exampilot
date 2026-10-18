import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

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
