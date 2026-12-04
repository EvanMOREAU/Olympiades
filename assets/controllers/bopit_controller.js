import { Controller } from '@hotwired/stimulus';
import { tick, isMuted } from '../sound.js';

/**
 * Défi Bop It, écran de la télé : quand l'arbitre tire un défi (`n` change), la roulette fait défiler les défis
 * puis s'arrête sur celui tiré, et l'écran l'annonce à voix haute.
 */
export default class extends Controller {
    static targets = ['wheel', 'label', 'mult'];
    static values = { n: Number, labels: Array, announce: String };

    connect() {
        this.seen = this.nValue; // à l'ouverture de la page : pas d'animation pour un défi déjà tiré
        this.ready = true;
    }

    disconnect() {
        this.ready = false;
        clearTimeout(this.timer);
    }

    nValueChanged() {
        if (!this.ready || this.nValue === this.seen || this.nValue === 0) return;
        this.seen = this.nValue;
        this.spin();
    }

    spin() {
        clearTimeout(this.timer);
        const final = this.labelTarget.textContent;
        const labels = this.labelsValue.filter((l) => l !== final);
        const wheel = this.wheelTarget;
        wheel.classList.add('is-spinning');
        wheel.classList.remove('is-landed');
        if (this.hasMultTarget) this.multTarget.style.visibility = 'hidden';
        let delay = 60;
        let i = Math.floor(Math.random() * Math.max(1, labels.length));
        const step = () => {
            if (!this.ready) return;
            if (delay > 380 || labels.length === 0) {
                this.labelTarget.textContent = final;
                wheel.classList.remove('is-spinning');
                wheel.classList.add('is-landed');
                if (this.hasMultTarget) this.multTarget.style.visibility = '';
                this.speak(this.announceValue);
                return;
            }
            this.labelTarget.textContent = labels[i++ % labels.length];
            tick(5);
            delay *= 1.16;
            this.timer = setTimeout(step, delay);
        };
        step();
    }

    speak(text) {
        if (!text || isMuted() || !('speechSynthesis' in window)) return;
        const utterance = new SpeechSynthesisUtterance(text);
        utterance.lang = 'fr-FR';
        utterance.rate = 1.05;
        const voice = window.speechSynthesis.getVoices().find((v) => v.lang?.startsWith('fr'));
        if (voice) utterance.voice = voice;
        window.speechSynthesis.cancel();
        window.speechSynthesis.speak(utterance);
    }
}
