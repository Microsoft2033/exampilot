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
