import { Controller } from '@hotwired/stimulus';
import { isMuted, setMuted, unlock } from '../sound.js';

/** Bouton « son » de l'écran TV : active / coupe les sons et débloque l'audio du navigateur. */
export default class extends Controller {
    connect() {
        this.render();
    }

    toggle() {
        unlock();
        setMuted(!isMuted());
        this.render();
    }

    render() {
        this.element.textContent = isMuted() ? '🔇' : '🔊';
        this.element.title = isMuted() ? 'Son coupé : cliquer pour l\'activer' : 'Son activé (chrono des épreuves)';
    }
}
