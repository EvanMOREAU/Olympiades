import { Controller } from '@hotwired/stimulus';

/** Compteur animé qui démarre dès que l'élément devient visible. */
export default class extends Controller {
    static values = { to: Number, duration: { type: Number, default: 1200 } };

    connect() {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.element.textContent = this.toValue;
            return;
        }
        this.observer = new IntersectionObserver((entries) => {
            if (entries.some((e) => e.isIntersecting)) {
                this.observer.disconnect();
                this.run();
            }
        });
        this.observer.observe(this.element);
    }

    disconnect() {
        this.observer?.disconnect();
        cancelAnimationFrame(this.frame);
    }

    run() {
        const start = performance.now();
        const step = (now) => {
            const t = Math.min((now - start) / this.durationValue, 1);
            const eased = 1 - Math.pow(1 - t, 3);
            this.element.textContent = Math.round(this.toValue * eased);
            if (t < 1) this.frame = requestAnimationFrame(step);
        };
        this.frame = requestAnimationFrame(step);
    }
}
