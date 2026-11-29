import { Controller } from '@hotwired/stimulus';

/** Vote d'un joueur pour le nom de son équipe (depuis son téléphone). */
export default class extends Controller {
    static targets = ['toast'];
    static values = { url: String };

    async toggle(event) {
        const button = event.currentTarget;
        button.classList.toggle('is-mine'); // retour visuel immédiat, confirmé par le serveur juste après
        this.element.dataset.paused = '1'; // un rafraîchissement déjà en route ne doit pas écraser ce retour visuel
        const body = new FormData();
        body.append('name', event.params.index);
        try {
            const response = await fetch(this.urlValue, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body,
            });
            const json = await response.json().catch(() => ({ ok: false, error: 'Réponse inattendue du serveur.' }));
            if (!json.ok) this.toast(json.error || 'Vote impossible.');
        } catch (e) {
            this.toast('Connexion perdue, réessaie.');
        } finally {
            delete this.element.dataset.paused;
            this.element.dispatchEvent(new CustomEvent('poll:refresh'));
        }
    }

    toast(message) {
        if (!this.hasToastTarget) return;
        this.toastTarget.textContent = message;
        this.toastTarget.hidden = false;
        clearTimeout(this.timer);
        this.timer = setTimeout(() => (this.toastTarget.hidden = true), 3500);
    }
}
