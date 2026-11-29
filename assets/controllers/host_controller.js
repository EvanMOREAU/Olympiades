import { Controller } from '@hotwired/stimulus';

/** Actions de l'administrateur sur l'écran TV : former les équipes, déplacer, exclure, renommer… */
export default class extends Controller {
    static targets = ['toast'];
    static values = { base: String, csrf: String };

    // ---- Appels serveur -------------------------------------------------

    async call(path, data = {}) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        try {
            const response = await fetch(this.baseValue + path, {
                method: 'POST',
                headers: { 'X-CSRF-Token': this.csrfValue, 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body,
                signal: AbortSignal.timeout(10000),
            });
            const json = await response.json().catch(() => ({ ok: false, error: 'Réponse inattendue du serveur.' }));
            if (!json.ok) this.toast(json.error || 'Action impossible.');
            return json.ok;
        } catch (e) {
            this.toast('Connexion perdue, réessaie.');
            return false;
        } finally {
            this.resume();
            this.element.dispatchEvent(new CustomEvent('poll:refresh'));
        }
    }

    /** Retour à l'accueil : la partie est fermée complètement (joueurs, scores, tout). */
    async leave(event) {
        const { confirm: message, home } = event.params;
        if (message && !window.confirm(message)) return;
        event.currentTarget.disabled = true;
        await this.call('/fermer');
        window.location.href = home;
    }

    post(event) {
        const { path, confirm: message } = event.params;
        if (message && !window.confirm(message)) return;
        event.currentTarget.disabled = true;
        this.call(path);
    }

    /** Formulaire de préparation d'une épreuve. */
    submit(event) {
        event.preventDefault();
        const form = event.currentTarget;
        this.call(form.dataset.hostPathParam, Object.fromEntries(new FormData(form)));
    }

    /** Programme des épreuves : ajouter, retirer, déplacer, changer le mode. */
    program(event) {
        const { op, type, index, mode } = event.params;
        const data = {};
        if (type !== undefined) data.type = type;
        if (index !== undefined) data.index = index;
        if (mode !== undefined) data.mode = mode;
        this.call(`/programme/${op}`, data);
    }

    /** Remplacer un joueur de l'épreuve (player vide = tiré au sort parmi les coéquipiers). */
    swap(event) {
        this.call('/epreuve/remplacer', { participant: event.params.participant, player: event.params.player ?? '' });
    }

    withdraw(event) {
        if (!window.confirm(`${event.params.name} ne joue pas cette épreuve (sans remplaçant) ?`)) return;
        this.call('/epreuve/retirer', { participant: event.params.participant });
    }

    /** Menu de remplacement ouvert : on fige le rafraîchissement pour ne pas le refermer. */
    menu(event) {
        if (event.currentTarget.open) this.pause();
        else this.resume();
    }

    capacity(event) {
        this.call('/capacite', { value: event.params.value });
    }

    movePlayer(event) {
        event.preventDefault();
        this.call(`/joueur/${event.params.player}/deplacer`, { team: event.params.team });
    }

    kick(event) {
        const { player, name } = event.params;
        if (!window.confirm(`Exclure ${name} de la partie ?`)) return;
        this.call(`/joueur/${player}/exclure`);
    }

    renameTeam(event) {
        const input = event.currentTarget;
        const name = input.value.trim();
        if (input.dataset.sent === name) return;
        input.dataset.sent = name;
        this.resume();
        this.call(`/equipe/${event.params.team}/renommer`, { name });
        if (event.type === 'keydown') input.blur();
    }

    // ---- Glisser-déposer ------------------------------------------------

    dragStart(event) {
        const chip = event.currentTarget;
        this.pause();
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', chip.dataset.playerId);
        chip.classList.add('is-dragging');
    }

    dragEnd(event) {
        event.currentTarget.classList.remove('is-dragging');
        this.resume();
    }

    dragOver(event) {
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        event.currentTarget.classList.add('is-over');
    }

    dragLeave(event) {
        if (!event.currentTarget.contains(event.relatedTarget)) event.currentTarget.classList.remove('is-over');
    }

    drop(event) {
        event.preventDefault();
        const zone = event.currentTarget;
        zone.classList.remove('is-over');
        const playerId = event.dataTransfer.getData('text/plain');
        if (!playerId) return;
        this.call(`/joueur/${playerId}/deplacer`, { team: zone.dataset.teamId });
    }

    // ---- Divers ---------------------------------------------------------

    pause() {
        this.element.dataset.paused = '1';
    }

    resume() {
        delete this.element.dataset.paused;
    }

    toast(message) {
        if (!this.hasToastTarget) return;
        this.toastTarget.textContent = message;
        this.toastTarget.hidden = false;
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => (this.toastTarget.hidden = true), 4000);
    }
}
