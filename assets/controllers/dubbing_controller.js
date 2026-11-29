import { Controller } from '@hotwired/stimulus';
import { extensionFor, openRecorder, openStage, playTake } from '../dubbing.js';

/**
 * Doublage express, écran de l'organisateur : choisir la scène de chaque joueur, suivre qui a enregistré,
 * rejouer un doublage ; la projection pour le vote est lancée par un arbitre (téléphone) et jouée ici.
 *
 * Les joueurs enregistrent leur voix depuis leur téléphone (dub_phone_controller.js) ; l'organisateur peut aussi
 * enregistrer ou refaire un doublage depuis cet écran (micro de l'ordinateur).
 */
export default class extends Controller {
    static values = { videos: Array, audioUrl: String, queue: Array, show: Object };

    /** Changement de scène dans la liste déroulante. */
    async choose(event) {
        try {
            await this.post(event.params.player, 'scene', { video: event.currentTarget.value });
        } catch (e) {
            this.toast(e.message);
        }
    }

    /** « Enregistrer » / « Refaire » depuis cet ordinateur. */
    async record(event) {
        const { player, name, team } = event.params;
        const select = event.currentTarget.closest('.dubbing__row').querySelector('select');
        try {
            const { video } = await this.post(player, 'scene', { video: select.value });
            openRecorder({
                title: `${team} · ${name}`,
                video,
                send: (blob) => this.post(player, 'enregistrer', {}, new File([blob], `doublage.${extensionFor(blob)}`, { type: blob.type })),
                done: () => this.element.dispatchEvent(new CustomEvent('poll:refresh', { bubbles: true, detail: { force: true } })),
            });
        } catch (e) {
            this.toast(e.message);
        }
    }

    /** « Revoir » : rejoue un doublage. */
    review(event) {
        const { player, name, team, video } = event.params;
        const scene = this.videosValue.find((v) => v.id === video);
        if (!scene) return this.toast('Scène introuvable.');
        openStage(async (stage) => {
            stage.title(`${team} · ${name}`, scene.label);
            await playTake(stage, { src: scene.src, audio: this.audioSrc(player) });
            if (!stage.closed) stage.actions([{ label: '↺ Rejouer', run: () => stage.restart() }, { label: 'Fermer', run: () => stage.close() }]);
        });
    }

    /**
     * Projection sur l'écran, commandée par un arbitre depuis son téléphone (état `show` : on, index, n).
     * Chaque ordre change `n` : l'écran joue alors le passage `index` (carte de l'équipe, puis la pub avec la voix
     * enregistrée), puis enchaîne tout seul sur le suivant en prévenant le serveur.
     */
    initialize() {
        this.lastN = null;
    }

    connect() {
        this.lastN = this.showValue.n ?? 0;
        // Page (re)chargée pendant une projection : on reprend là où elle en est.
        if (this.showValue.on && !document.querySelector('.dub-overlay[data-dub-show]')) this.playShow(this.showValue);
    }

    disconnect() {
        this.closeShow();
    }

    showValueChanged(show) {
        if (this.lastN === null || show.n === this.lastN) return;
        this.lastN = show.n;
        if (show.on) this.playShow(show);
        else this.closeShow();
    }

    closeShow() {
        document.querySelector('.dub-overlay[data-dub-show]')?.dispatchEvent(new CustomEvent('dub:close'));
    }

    playShow(show) {
        const queue = this.queueValue;
        const item = queue[show.index];
        const scene = item && this.videosValue.find((v) => v.id === item.video);
        if (!item || !scene) return;
        const last = show.index + 1 >= queue.length;
        openStage(async (stage) => {
            stage.root.dataset.dubShow = String(show.n);
            stage.title(`${item.emoji} ${item.team}`, `${item.name} · ${scene.label}`, item.color);
            await stage.card(`${item.emoji} ${item.team}`, `${item.name} · doublage ${show.index + 1}/${queue.length}`, item.color, 2200);
            if (stage.closed) return;
            const played = await playTake(stage, { src: scene.src, audio: this.audioSrc(item.player) });
            if (stage.closed) return;
            if (!played) {
                stage.say('🔇 Le navigateur bloque le son : touche le bouton pour lancer ce doublage.');
                stage.actions([{ label: '▶ Lancer ce doublage', primary: true, run: () => this.playShow(this.showValue) }]);
                return;
            }
            await stage.wait(1200);
            if (stage.closed) return;
            if (last) {
                await stage.card('🎞 Doublages terminés', 'Place au vote du public !', '#ffc94a', 4000);
                if (stage.closed) return;
            }
            // Enchaînement : « next » n'a d'effet que si l'arbitre n'a pas changé de passage entre-temps.
            this.postShow('next', { from: show.index }).catch(() => {
                stage.say('Passage terminé : un arbitre peut lancer le suivant.');
            });
        });
    }

    async postShow(op, data = {}) {
        const host = this.element.closest('[data-controller~="host"]');
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        const response = await fetch(`${host.dataset.hostBaseValue}/doublage/projection/${op}`, {
            method: 'POST',
            headers: { 'X-CSRF-Token': host.dataset.hostCsrfValue, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
            signal: AbortSignal.timeout(15000),
        });
        const json = await response.json().catch(() => ({ ok: false }));
        if (!json.ok) throw new Error(json.error || 'Action impossible.');
    }

    audioSrc(player) {
        return `${this.audioUrlValue}/${player}/audio?t=${Date.now()}`;
    }

    async post(player, op, data = {}, file = null) {
        const host = this.element.closest('[data-controller~="host"]');
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        if (file) body.append('audio', file);
        const response = await fetch(`${host.dataset.hostBaseValue}/doublage/${player}/${op}`, {
            method: 'POST',
            headers: { 'X-CSRF-Token': host.dataset.hostCsrfValue, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
            signal: AbortSignal.timeout(30000),
        });
        const json = await response.json().catch(() => ({ ok: false, error: 'Réponse inattendue du serveur.' }));
        if (!json.ok) throw new Error(json.error || 'Action impossible.');
        return json;
    }

    toast(message) {
        const toast = document.querySelector('[data-host-target="toast"]');
        if (!toast) return window.alert(message);
        toast.textContent = message;
        toast.hidden = false;
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => (toast.hidden = true), 5000);
    }
}
