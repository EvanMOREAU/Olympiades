import { Controller } from '@hotwired/stimulus';

/**
 * Blind test, téléphone : liste des musiques reconnues. Elle est gardée dans le téléphone (au cas où la page se
 * recharge) et envoyée automatiquement quelques secondes après la dernière frappe, en quittant le champ, ou au bouton.
 */
export default class extends Controller {
    static targets = ['text', 'status'];
    static values = { url: String, key: String };

    connect() {
        try {
            const draft = window.localStorage.getItem(this.keyValue);
            // Brouillon plus complet que ce que le serveur connaît (envoi interrompu) : on le reprend.
            if (draft !== null && draft.trim() !== '' && draft.trim() !== this.textTarget.value.trim()) {
                this.textTarget.value = draft;
                this.dirty = true;
                this.schedule();
            }
        } catch (e) {
            // stockage indisponible
        }
    }

    disconnect() {
        clearTimeout(this.timer);
        if (this.dirty) this.send();
    }

    changed() {
        this.dirty = true;
        try {
            window.localStorage.setItem(this.keyValue, this.textTarget.value);
        } catch (e) {
            // ignoré
        }
        this.status('✏️ Modifications en cours…');
        this.schedule();
    }

    schedule() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.send(), 2500);
    }

    async send(event) {
        event?.preventDefault?.();
        clearTimeout(this.timer);
        if (event?.type === 'blur' && !this.dirty) return;
        const text = this.textTarget.value;
        const count = text.split(/\n/).filter((l) => l.trim() !== '').length;
        const body = new FormData();
        body.append('answers', text);
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body,
                signal: AbortSignal.timeout(10000),
            });
            const json = await response.json().catch(() => ({ ok: false, error: 'Réponse inattendue du serveur.' }));
            if (json.ok) {
                this.dirty = false;
                this.status(`✅ Liste envoyée (${count} musique${count > 1 ? 's' : ''}) : tu peux encore la compléter.`);
                if (event?.type === 'submit' && navigator.vibrate) navigator.vibrate(40);
            } else {
                this.status(`⚠️ ${json.error || 'Envoi impossible.'}`);
            }
        } catch (e) {
            this.status('⚠️ Connexion perdue : ta liste est gardée, elle repartira toute seule.');
            this.schedule();
        }
    }

    status(text) {
        if (this.hasStatusTarget) this.statusTarget.textContent = text;
    }
}
