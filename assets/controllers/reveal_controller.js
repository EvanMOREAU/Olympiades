import { Controller } from '@hotwired/stimulus';

/** Fait apparaître l'élément en douceur quand il entre dans l'écran. */
export default class extends Controller {
    connect() {
        this.element.classList.add('reveal--ready');
        this.observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    this.element.classList.add('is-visible');
                    this.observer.disconnect();
                }
            },
            { threshold: 0.15 },
        );
        this.observer.observe(this.element);
    }

    disconnect() {
        this.observer?.disconnect();
    }
}
