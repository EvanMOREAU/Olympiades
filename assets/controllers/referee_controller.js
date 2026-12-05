import { Controller } from '@hotwired/stimulus';

/**
 * Console de l'arbitre. Les actions irréversibles (« a rigolé », « terminer ») demandent
 * une confirmation par second appui, pour éviter les erreurs de pouce.
 */
export default class extends Controller {
    static targets = ['toast'];
    static values = { url: String };

    laugh(event) {
        this.confirmThen(event.currentTarget, event.params.label, () => this.send('rire', { team: event.params.team }));
    }

    finish(event) {
        this.confirmThen(event.currentTarget, 'Confirmer : terminer l\'épreuve', () => this.send('terminer'));
    }

    /** Préparer la prochaine épreuve du programme (formulaire). */
    prepare(event) {
        event.preventDefault();
        this.send('preparer', Object.fromEntries(new FormData(event.currentTarget)));
    }

    /** Action simple : demarrer, cloturer… */
    run(event) {
        this.send(event.params.action);
    }

    /** Action à confirmer par second appui : annuler, soiree… */
    runConfirm(event) {
        this.confirmThen(event.currentTarget, event.params.label, () => this.send(event.params.action));
    }

    /** Remplacer (player vide = automatique) ou retirer un joueur de l'épreuve. */
    swap(event) {
        delete this.element.dataset.paused;
        this.send('remplacer', { participant: event.params.participant, player: event.params.player ?? '' });
    }

    withdraw(event) {
        this.confirmThen(event.currentTarget, 'Confirmer : retirer', () => this.send('retirer', { participant: event.params.participant }));
    }

    /** Un menu de changement est ouvert : on fige le rafraîchissement pour ne pas le refermer. */
    menu(event) {
        if (event.currentTarget.open) this.element.dataset.paused = '1';
        else if (!this.element.querySelector('details[open]')) delete this.element.dataset.paused;
    }

    both(event) {
        this.confirmThen(event.currentTarget, 'Confirmer : les deux ont rigolé', () => this.send('deux'));
    }

    closeMenu(event) {
        event.currentTarget.closest('details').open = false;
        if (!this.element.querySelector('details[open]')) delete this.element.dataset.paused;
    }

    /** Lancer / arrêter la vidéo des règles sur la télé. */
    video(event) {
        this.send('video', { stop: event.params.stop ? '1' : '' });
    }

    /** Projection des doublages sur l'écran : start, next, prev, replay, stop. */
    projection(event) {
        this.send('projection', { op: event.params.op });
    }

    /** Blind test : lancer une manche, passer un extrait, révéler… (op + value éventuelle). */
    blind(event) {
        this.send('blindtest', { op: event.params.op, value: event.params.value ?? '' });
    }

    blindConfirm(event) {
        this.confirmThen(event.currentTarget, event.params.label, () => this.send('blindtest', { op: event.params.op }));
    }

    /** Blind test : l'équipe a trouvé (ou non) cette musique. */
    blindMark(event) {
        this.send('blindtest', { op: 'marquer', team: event.params.team, track: event.params.track, part: event.params.part, found: event.params.found });
    }

    /** Défi Bop It : tirer le défi, passer un joueur. */
    bop(event) {
        this.send('bopit', { op: event.params.op });
    }

    bopConfirm(event) {
        this.confirmThen(event.currentTarget, event.params.label, () => this.send('bopit', { op: event.params.op }));
    }

    /** Défi Bop It : score annoncé par le jouet. */
    bopScore(event) {
        event.preventDefault();
        const input = event.currentTarget.elements.score;
        this.send('bopit', { op: 'score', score: input.value });
        input.value = '';
        input.blur();
    }

    /** Tirer la carte suivante (joueur en piste ou arbitre qui surveille l'équipe). */
    card(event) {
        this.send('carte', { team: event.params.team ?? '' });
    }

    /** Passer la main au joueur suivant de l'équipe. */
    actor(event) {
        this.send('acteur', { team: event.params.team });
    }

    chrono(event) {
        this.send('chrono', { stop: event.params.stop ? '1' : '0' });
    }

    nobody() {
        this.send('rien');
    }

    adjust(event) {
        this.send('ajuster', { team: event.params.team, delta: event.params.delta });
    }

    // ---- interne -----------------------------------------------------------

    confirmThen(button, label, action) {
        if (button.dataset.armed === '1') {
            this.disarm(button);
            action();
            return;
        }
        this.disarm(this.armedButton);
        this.armedButton = button;
        button.dataset.armed = '1';
        button.dataset.original = button.innerHTML;
        button.textContent = label || 'Confirmer ?';
        button.classList.add('is-armed');
        this.element.dataset.paused = '1'; // on fige le rafraîchissement le temps de confirmer
        this.armTimer = setTimeout(() => this.disarm(button), 3500);
    }

    disarm(button) {
        clearTimeout(this.armTimer);
        if (button && button.dataset.armed === '1') {
            button.innerHTML = button.dataset.original;
            button.classList.remove('is-armed');
            delete button.dataset.armed;
        }
        delete this.element.dataset.paused;
    }

    async send(action, data = {}) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        try {
            const response = await fetch(`${this.urlValue}/${action}`, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                body,
                signal: AbortSignal.timeout(10000),
            });
            const json = await response.json().catch(() => ({ ok: false, error: 'Réponse inattendue du serveur.' }));
            if (!json.ok) this.toast(json.error || 'Action impossible.');
            else if (navigator.vibrate) navigator.vibrate(40);
        } catch (e) {
            this.toast('Connexion perdue, réessaie.');
        } finally {
            this.element.dispatchEvent(new CustomEvent('poll:refresh'));
        }
    }

    toast(message) {
        if (!this.hasToastTarget) return;
        this.toastTarget.textContent = message;
        this.toastTarget.hidden = false;
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => (this.toastTarget.hidden = true), 3500);
    }
}
