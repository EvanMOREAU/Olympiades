import { Controller } from '@hotwired/stimulus';
import { openStage, playTake } from '../dubbing.js';

/**
 * Doublage express, écran principal : joue la projection des doublages quand un arbitre la lance depuis son téléphone
 * (aucune commande ici). Les joueurs enregistrent depuis leur téléphone (dubphone_controller.js).
 */
export default class extends Controller {
    static values = { videos: Array, audioUrl: String, queue: Array, show: Object };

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
            await stage.card(item.team, `${item.name} double « ${scene.label} »`, item.color, 3200, {
                kicker: `Équipe n°${item.teamNo} · doublage ${show.index + 1} sur ${queue.length}`,
                emoji: item.emoji,
            });
            if (stage.closed) return;
            // La scène glisse à l'écran (animation CSS), puis la pub et la voix partent ensemble.
            stage.root.classList.add('dub-overlay--reveal');
            setTimeout(() => stage.root.classList.remove('dub-overlay--reveal'), 1200);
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
                await stage.card('Doublages terminés', 'Place au vote du public !', '#ffc94a', 4500, { emoji: '🎞' });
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
}
