import { Controller } from '@hotwired/stimulus';
import { extensionFor, micProblem, openRecorder, sceneUrl } from '../dubbing.js';

/**
 * Doublage express, téléphone du joueur : il reçoit sa scène, enregistre sa voix par-dessus avec le micro
 * du téléphone, vérifie le résultat, puis l'enregistrement part sur le serveur (il passera sur la télé).
 */
export default class extends Controller {
    static values = { url: String, name: String, team: String };

    /** La scène d'aperçu reste muette : la voix du joueur remplace le son d'origine. */
    connect() {
        this.element.querySelectorAll('video').forEach(async (video) => {
            video.muted = true;
            video.addEventListener('volumechange', () => { video.muted = true; });
            // Lecture depuis la mémoire (scène téléchargée en entier) : plus fiable que le flux sur mobile.
            const src = video.getAttribute('src')?.split('#')[0];
            if (!src || src.startsWith('blob:')) return;
            const url = await sceneUrl(src);
            if (video.isConnected && url !== src) {
                video.src = url;
                video.addEventListener('loadedmetadata', () => { if (video.duration > 1.5) video.currentTime = 1; }, { once: true });
            }
        });
    }

    /** « Enregistrer mon doublage » / « Refaire ». */
    async record() {
        const problem = micProblem();
        if (problem) return this.toast(problem);
        try {
            const { video } = await this.post('scene', { keep: '1' });
            openRecorder({
                title: `${this.teamValue} · ${this.nameValue}`,
                video,
                send: (blob) => this.post('enregistrer', {}, new File([blob], `doublage.${extensionFor(blob)}`, { type: blob.type })),
                done: () => this.element.dispatchEvent(new CustomEvent('poll:refresh', { bubbles: true, detail: { force: true } })),
            });
        } catch (e) {
            this.toast(e.message);
        }
    }

    /** « Autre scène » : tire une autre scène au hasard (avant d'enregistrer). */
    async another() {
        try {
            await this.post('scene');
            this.element.dispatchEvent(new CustomEvent('poll:refresh', { bubbles: true, detail: { force: true } }));
        } catch (e) {
            this.toast(e.message);
        }
    }

    async post(op, data = {}, file = null) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        if (file) body.append('audio', file);
        const response = await fetch(`${this.urlValue}/${op}`, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
            signal: AbortSignal.timeout(30000),
        });
        const json = await response.json().catch(() => ({ ok: false, error: 'Réponse inattendue du serveur.' }));
        if (!json.ok) throw new Error(json.error || 'Action impossible.');
        return json;
    }

    toast(message) {
        const toast = document.querySelector('.toast');
        if (!toast) return window.alert(message);
        toast.textContent = message;
        toast.hidden = false;
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => (toast.hidden = true), 5000);
    }
}
