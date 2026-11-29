import { Controller } from '@hotwired/stimulus';
import { tick, end } from '../sound.js';

/**
 * Compte à rebours synchronisé sur l'horloge du serveur (les téléphones peuvent avoir des heures différentes).
 * Sur l'écran TV (data-timer-sound-value) : tic-tac sur les 5 dernières secondes, buzzer à la fin
 * ou quand l'arbitre arrête le chrono.
 */
export default class extends Controller {
    static targets = ['text'];
    static values = { end: Number, now: Number, sound: Boolean };

    connect() {
        this.offset = this.nowValue * 1000 - Date.now();
        this.lastSecond = null;
        this.wasRunning = false;
        this.tick();
        this.timer = setInterval(() => this.tick(), 100);
    }

    disconnect() {
        clearInterval(this.timer);
    }

    tick() {
        const left = Math.max(0, Math.ceil((this.endValue * 1000 - (Date.now() + this.offset)) / 1000));
        this.textTarget.textContent = left === 0 ? 'Temps écoulé !' : String(left);
        this.element.classList.toggle('is-low', left > 0 && left <= 10);
        this.element.classList.toggle('is-over', left === 0);

        if (left > 0) this.wasRunning = true;
        if (left !== this.lastSecond) {
            const previous = this.lastSecond;
            this.lastSecond = left;
            if (this.soundValue) {
                if (left > 0 && left <= 5) tick(left);
                // On ne sonne que si le chrono tournait sous nos yeux (pas à l'ouverture d'une page déjà terminée).
                if (left === 0 && this.wasRunning && previous !== null) end();
            }
            if (left === 0 && this.wasRunning && previous !== null && navigator.vibrate) navigator.vibrate([200, 100, 200]);
        }
    }
}
