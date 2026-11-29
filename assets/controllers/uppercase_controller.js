import { Controller } from '@hotwired/stimulus';

/** Met le code de partie en majuscules et retire les caractères inutiles pendant la frappe. */
export default class extends Controller {
    connect() {
        this.onInput = () => {
            const clean = this.element.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
            if (clean !== this.element.value) this.element.value = clean;
        };
        this.element.addEventListener('input', this.onInput);
    }

    disconnect() {
        this.element.removeEventListener('input', this.onInput);
    }
}
