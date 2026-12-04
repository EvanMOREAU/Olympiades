import { Controller } from '@hotwired/stimulus';
import { tick } from '../sound.js';

/**
 * Blind test, écran de la télé : joue les extraits.
 * - Écoute : compte à rebours, extrait (au plus MAX_SECONDS), puis l'écran prévient le serveur qu'il passe au suivant
 *   (« from » = l'extrait qu'il vient de finir : sans effet si l'arbitre a déjà avancé entre-temps).
 * - Révélation : l'extrait révélé est rejoué pendant que l'arbitre corrige.
 * Chaque changement d'état côté serveur change `key` : c'est ce qui déclenche la lecture.
 * Le lecteur est unique pour la page (hors du fragment rafraîchi) : un rafraîchissement ne coupe jamais le son.
 */
const MAX_SECONDS = 40;
const REVEAL_SECONDS = 25;
let player = null;
let playingKey = null;

function audio() {
    if (!player) {
        player = new Audio();
        player.preload = 'auto';
    }
    return player;
}

export default class extends Controller {
    static targets = ['count', 'unlock'];
    static values = { phase: String, index: Number, key: String, sources: Array };

    connect() {
        this.ready = true;
        this.apply();
    }

    disconnect() {
        this.ready = false;
        this.clear();
        // L'épreuve n'est plus affichée (terminée, annulée) : silence.
        setTimeout(() => {
            if (!document.querySelector('[data-controller~="blindtest"]')) this.stop();
        }, 300);
    }

    keyValueChanged() {
        if (this.ready) this.apply();
    }

    apply() {
        if (playingKey === this.keyValue) return;
        playingKey = this.keyValue;
        this.clear();
        if (this.phaseValue === 'listen') this.listen(this.indexValue);
        else if (this.phaseValue === 'reveal') this.reveal(this.indexValue);
        else this.stop();
    }

    // ---- Écoute -------------------------------------------------------------

    async listen(index) {
        this.stop();
        const src = this.sourcesValue[index];
        if (!src) return;
        const key = this.keyValue;
        // Compte à rebours avant chaque extrait (laisse le temps à tout le monde de se taire).
        for (const n of [3, 2, 1]) {
            if (key !== playingKey) return;
            this.countdown(n);
            tick(4);
            await this.wait(900);
        }
        if (key !== playingKey) return;
        this.countdown(null);
        this.preload(this.sourcesValue[index + 1]);
        this.play(src, MAX_SECONDS, () => this.finished(index, key));
    }

    /** Extrait terminé : on passe au suivant (si personne ne l'a fait avant nous). */
    async finished(index, key) {
        if (key !== playingKey) return;
        await this.wait(800);
        const host = this.element.closest('[data-controller~="host"]');
        if (!host) return;
        const body = new FormData();
        body.append('from', String(index));
        try {
            await fetch(`${host.dataset.hostBaseValue}/blindtest/suivant`, {
                method: 'POST',
                headers: { 'X-CSRF-Token': host.dataset.hostCsrfValue, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body,
                signal: AbortSignal.timeout(10000),
            });
        } catch (e) {
            // réseau : l'arbitre peut passer l'extrait depuis son téléphone
        }
        host.dispatchEvent(new CustomEvent('poll:refresh', { detail: { force: true } }));
    }

    // ---- Révélation ---------------------------------------------------------

    reveal(index) {
        const src = this.sourcesValue[index];
        if (src) this.play(src, REVEAL_SECONDS, null);
    }

    // ---- Lecture ------------------------------------------------------------

    play(src, maxSeconds, onEnd) {
        const a = audio();
        this.stop();
        a.src = src;
        a.currentTime = 0;
        a.volume = 1;
        let done = false;
        const end = () => {
            if (done) return;
            done = true;
            a.onended = a.onerror = null;
            clearTimeout(this.capTimer);
            this.fadeOut(() => onEnd?.());
        };
        a.onended = end;
        // Fichier illisible : on n'immobilise pas la partie.
        a.onerror = () => setTimeout(end, 1500);
        this.capTimer = setTimeout(end, maxSeconds * 1000);
        this.pending = () => this.play(src, maxSeconds, onEnd);
        a.play().then(() => {
            if (this.hasUnlockTarget) this.unlockTarget.hidden = true;
        }).catch(() => {
            // Lecture bloquée par le navigateur (aucun clic sur cette page) : un clic sur le bouton la relance.
            clearTimeout(this.capTimer);
            a.onended = a.onerror = null;
            if (this.hasUnlockTarget) this.unlockTarget.hidden = false;
        });
    }

    unlock() {
        this.unlockTarget.hidden = true;
        this.pending?.();
    }

    preload(src) {
        if (!src) return;
        this.next = new Audio();
        this.next.preload = 'auto';
        this.next.src = src;
    }

    fadeOut(then) {
        const a = audio();
        clearInterval(this.fadeTimer);
        this.fadeTimer = setInterval(() => {
            a.volume = Math.max(0, a.volume - 0.1);
            if (a.volume <= 0.01) {
                clearInterval(this.fadeTimer);
                a.pause();
                a.volume = 1;
                then();
            }
        }, 80);
    }

    stop() {
        clearInterval(this.fadeTimer);
        clearTimeout(this.capTimer);
        if (player) {
            player.onended = player.onerror = null;
            player.pause();
        }
    }

    clear() {
        clearTimeout(this.waitTimer);
        this.countdown(null);
        this.pending = null;
        if (this.hasUnlockTarget) this.unlockTarget.hidden = true;
    }

    countdown(n) {
        if (!this.hasCountTarget) return;
        this.countTarget.hidden = n === null;
        this.countTarget.textContent = n === null ? '' : String(n);
    }

    wait(ms) {
        return new Promise((resolve) => {
            this.waitTimer = setTimeout(resolve, ms);
        });
    }
}
