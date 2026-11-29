import { Controller } from '@hotwired/stimulus';
import { extensionFor, openRecorder, openStage, playTake } from '../dubbing.js';

/**
 * Doublage express, écran de l'organisateur : choisir la scène de chaque joueur, suivre qui a enregistré,
 * rejouer un doublage et projeter tous les doublages pour le vote.
 *
 * Les joueurs enregistrent leur voix depuis leur téléphone (dub_phone_controller.js) ; l'organisateur peut aussi
 * enregistrer ou refaire un doublage depuis cet écran (micro de l'ordinateur).
 */
export default class extends Controller {
    static values = { videos: Array, audioUrl: String };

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

    /** « Projeter les doublages » : tous les doublages à la suite, équipes en alternance. */
    show(event) {
        const queue = event.params.queue ?? [];
        if (queue.length === 0) return;
        openStage(async (stage) => {
            for (const [index, item] of queue.entries()) {
                const scene = this.videosValue.find((v) => v.id === item.video);
                if (!scene) continue;
                stage.title(`${item.emoji} ${item.team}`, `${item.name} · ${scene.label}`, item.color);
                await stage.card(`${item.emoji} ${item.team}`, `${item.name} · doublage ${index + 1}/${queue.length}`, item.color, 2200);
                if (stage.closed) return;
                await playTake(stage, { src: scene.src, audio: this.audioSrc(item.player) });
                if (stage.closed) return;
                await stage.wait(900);
            }
            if (stage.closed) return;
            stage.title('🎞 Doublages terminés', 'Place au vote du public !');
            stage.actions([{ label: '↺ Tout revoir', run: () => stage.restart() }, { label: 'Fermer', run: () => stage.close() }]);
        });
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
