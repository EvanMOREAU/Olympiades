/**
 * Sons de l'écran de jeu (TV), synthétisés avec Web Audio : aucun fichier à charger.
 * Le navigateur n'autorise le son qu'après un clic sur la page : le premier clic de l'hôte le débloque.
 */
let context = null;
let muted = false;
try {
    muted = window.localStorage.getItem('olympiades-muted') === '1';
} catch (e) {
    // stockage indisponible : le son reste activé
}

function ctx() {
    if (!context) {
        const Ctx = window.AudioContext || window.webkitAudioContext;
        if (!Ctx) return null;
        context = new Ctx();
    }
    return context;
}

export function unlock() {
    const c = ctx();
    if (c && c.state === 'suspended') c.resume();
}

export function isMuted() {
    return muted;
}

export function setMuted(value) {
    muted = value;
    try {
        window.localStorage.setItem('olympiades-muted', value ? '1' : '0');
    } catch (e) {
        // ignoré
    }
    if (!value) unlock();
}

function beep({ freq, duration = 0.12, type = 'square', volume = 0.25, at = 0, slideTo = null }) {
    const c = ctx();
    if (!c || muted || c.state !== 'running') return;
    const start = c.currentTime + at;
    const osc = c.createOscillator();
    const gain = c.createGain();
    osc.type = type;
    osc.frequency.setValueAtTime(freq, start);
    if (slideTo) osc.frequency.exponentialRampToValueAtTime(slideTo, start + duration);
    gain.gain.setValueAtTime(0.0001, start);
    gain.gain.exponentialRampToValueAtTime(volume, start + 0.01);
    gain.gain.exponentialRampToValueAtTime(0.0001, start + duration);
    osc.connect(gain).connect(c.destination);
    osc.start(start);
    osc.stop(start + duration + 0.02);
}

/** Tic de pression sur les dernières secondes : de plus en plus aigu et insistant. */
export function tick(secondsLeft) {
    const step = 5 - Math.min(5, Math.max(1, secondsLeft));
    beep({ freq: 760 + step * 140, duration: 0.09, volume: 0.28 });
    if (secondsLeft <= 2) beep({ freq: 760 + step * 140, duration: 0.09, volume: 0.28, at: 0.2 });
}

/** Temps écoulé (ou chrono arrêté) : trois coups de buzzer descendants. */
export function end() {
    beep({ freq: 880, slideTo: 440, duration: 0.45, type: 'sawtooth', volume: 0.35 });
    beep({ freq: 880, slideTo: 440, duration: 0.45, type: 'sawtooth', volume: 0.35, at: 0.55 });
    beep({ freq: 660, slideTo: 220, duration: 0.9, type: 'sawtooth', volume: 0.4, at: 1.1 });
}

document.addEventListener('pointerdown', unlock, { once: true });
document.addEventListener('keydown', unlock, { once: true });
