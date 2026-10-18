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

document.querySelectorAll('[data-ai-voice-controls]').forEach((controls) => {
    const player = window.speechSynthesis;
    const supported = Boolean(player && window.SpeechSynthesisUtterance);
    const answer = controls.closest('.ai-tutor-answer')?.querySelector('.ai-tutor-answer-text');
    const status = controls.querySelector('.ai-voice-status');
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

    const splitForSpeech = (text) => {
        const sentences = text.match(/[^.!?]+[.!?]+|[^.!?]+$/g) || [text];
        const result = [];
        let chunk = '';

        sentences.forEach((sentence) => {
            const words = sentence.trim().split(/\s+/);
            words.forEach((word) => {
                const next = chunk ? `${chunk} ${word}` : word;
                if (next.length > 220 && chunk) {
                    result.push(chunk);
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
        const englishVoice = player.getVoices().find((voice) => /^en-NG/i.test(voice.lang))
            || player.getVoices().find((voice) => /^en/i.test(voice.lang));
        if (englishVoice) utterance.voice = englishVoice;
        utterance.onend = () => {
            if (generation !== playbackGeneration) return;
            currentChunk += 1;
            speakNextChunk(generation);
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
        chunks = splitForSpeech(answer?.textContent?.trim() || '');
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
});
