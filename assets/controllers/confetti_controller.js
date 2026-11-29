import { Controller } from '@hotwired/stimulus';

/** Pluie de confettis dorés / aux couleurs des équipes sur un <canvas>. */
export default class extends Controller {
    static targets = ['canvas'];
    static values = { auto: Boolean };

    static COLORS = ['#ffc94a', '#ff5a3c', '#25b4ff', '#7c5cff', '#fff6dc', '#3ddc97'];

    connect() {
        this.pieces = [];
        this.ctx = this.canvasTarget.getContext('2d');
        this.resize();
        this.onResize = () => this.resize();
        window.addEventListener('resize', this.onResize);
        if (this.autoValue && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.burst();
        }
    }

    disconnect() {
        window.removeEventListener('resize', this.onResize);
        cancelAnimationFrame(this.frame);
    }

    resize() {
        const rect = this.canvasTarget.getBoundingClientRect();
        this.canvasTarget.width = rect.width * devicePixelRatio;
        this.canvasTarget.height = rect.height * devicePixelRatio;
        this.ctx.setTransform(devicePixelRatio, 0, 0, devicePixelRatio, 0, 0);
        this.w = rect.width;
        this.h = rect.height;
    }

    burst() {
        const colors = this.constructor.COLORS;
        for (let i = 0; i < 140; i++) {
            const fromLeft = i % 2 === 0;
            this.pieces.push({
                x: fromLeft ? 0 : this.w,
                y: this.h * 0.35,
                vx: (fromLeft ? 1 : -1) * (3 + Math.random() * 9),
                vy: -(4 + Math.random() * 10),
                size: 5 + Math.random() * 7,
                rot: Math.random() * Math.PI,
                vr: (Math.random() - 0.5) * 0.4,
                color: colors[(Math.random() * colors.length) | 0],
                life: 1,
            });
        }
        if (!this.frame) this.tick();
    }

    tick() {
        const { ctx } = this;
        ctx.clearRect(0, 0, this.w, this.h);
        this.pieces = this.pieces.filter((p) => p.life > 0 && p.y < this.h + 20);
        for (const p of this.pieces) {
            p.vy += 0.22;
            p.vx *= 0.99;
            p.x += p.vx;
            p.y += p.vy;
            p.rot += p.vr;
            p.life -= 0.0035;
            ctx.save();
            ctx.globalAlpha = Math.max(p.life, 0);
            ctx.translate(p.x, p.y);
            ctx.rotate(p.rot);
            ctx.fillStyle = p.color;
            ctx.fillRect(-p.size / 2, -p.size / 4, p.size, p.size / 2);
            ctx.restore();
        }
        this.frame = this.pieces.length ? requestAnimationFrame(() => this.tick()) : null;
        if (!this.frame) ctx.clearRect(0, 0, this.w, this.h);
    }
}
