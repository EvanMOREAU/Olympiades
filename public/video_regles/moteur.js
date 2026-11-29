/* Moteur d'animation des vidéos de règles (canvas 2D, 1280×720).
 * Chaque mini-jeu (jeux.js) décrit ses scènes de façon déclarative ; render(t) calcule l'image à l'instant t.
 * Utilisé en direct (video.html?jeu=…) et par build.py, qui capture les images puis assemble le MP4.
 */
const cv = document.getElementById('c'), g = cv.getContext('2d');
const W = cv.width, H = cv.height;
const FONT = "'Segoe UI', 'Helvetica Neue', Arial, sans-serif";
const EMOJI_FONT = "'Segoe UI Emoji', 'Apple Color Emoji', 'Noto Color Emoji', sans-serif";

const clamp = (x, a = 0, b = 1) => Math.min(b, Math.max(a, x));
const prog = (t, a, b) => clamp((t - a) / (b - a));
const lerp = (a, b, p) => a + (b - a) * p;
const easeOut = (x) => 1 - Math.pow(1 - x, 3);
const easeInOut = (x) => (x < 0.5 ? 2 * x * x : 1 - Math.pow(-2 * x + 2, 2) / 2);
const easeBack = (x) => { const c = 1.70158; return 1 + (c + 1) * Math.pow(x - 1, 3) + c * Math.pow(x - 1, 2); };

function roundRect(x, y, w, h, r) {
    g.beginPath(); g.moveTo(x + r, y);
    g.arcTo(x + w, y, x + w, y + h, r); g.arcTo(x + w, y + h, x, y + h, r);
    g.arcTo(x, y + h, x, y, r); g.arcTo(x, y, x + w, y, r); g.closePath();
}
function texte(s, x, y, taille, couleur = '#fff', poids = '700', align = 'center') {
    g.font = `${poids} ${taille}px ${FONT}, ${EMOJI_FONT}`; g.fillStyle = couleur;
    g.textAlign = align; g.textBaseline = 'middle'; g.fillText(s, x, y);
}

function fond(t) {
    const d = g.createLinearGradient(0, 0, W, H);
    d.addColorStop(0, '#1e1b4b'); d.addColorStop(1, '#4c1d95');
    g.fillStyle = d; g.fillRect(0, 0, W, H);
    for (let i = 0; i < 6; i++) {
        g.fillStyle = `rgba(255,255,255,${0.04 + (i % 3) * 0.015})`;
        g.beginPath();
        g.arc((i * 260 + t * 18 * (i % 2 ? 1 : -1) + W * 10) % (W + 200) - 100, 120 + i * 110, 70 + i * 14, 0, 7);
        g.fill();
    }
}
function sousTitre(s, a) {
    if (!s) return;
    g.save(); g.globalAlpha = a;
    g.font = `600 34px ${FONT}`;
    const w = Math.min(W - 80, g.measureText(s).width + 60);
    g.fillStyle = 'rgba(0,0,0,.6)'; roundRect(W / 2 - w / 2, H - 110, w, 70, 18); g.fill();
    texte(s, W / 2, H - 74, 34, '#fff', '600');
    g.restore();
}
function etiquette(s) {
    g.font = `700 26px ${FONT}`;
    const w = g.measureText(s).width + 56;
    g.fillStyle = 'rgba(255,255,255,.15)'; roundRect(40, 36, w, 54, 27); g.fill();
    texte(s, 68, 63, 26, '#fff', '700', 'left');
}

function confettis(t) {
    for (let i = 0; i < 60; i++) {
        const r = (i * 9301 + 49297) % 233280 / 233280;
        const x = r * W, y = (t * (160 + r * 220) + i * 37) % (H + 40) - 20;
        g.fillStyle = ['#fbbf24', '#ff6b6b', '#4dabf7', '#10b981', '#c4b5fd'][i % 5];
        g.save(); g.translate(x, y); g.rotate(t * 3 + i); g.fillRect(-6, -3, 12, 6); g.restore();
    }
}

/* ====== Éléments déclaratifs ======
 * Communs : x, y, at (apparition, s), out (disparition), mv [t0, t1, x1, y1] (déplacement),
 *           fx 'bob' | 'shake' | 'pulse' | 'spin' (+ fxFrom), pop:false (pas d'effet d'apparition).
 * Types : emoji, text, tile, card, timer, bar, counter, confetti. */
function dessinerItem(it, t) {
    const at = it.at ?? 0;
    if (t < at) return;
    if (it.k === 'confetti') { confettis(t - at); return; }
    const entree = prog(t, at, at + 0.5);
    let a = entree;
    if (it.out != null) a = Math.min(a, 1 - prog(t, it.out, it.out + 0.35));
    if (a <= 0) return;
    let x = it.x, y = it.y;
    if (it.mv) {
        const p = easeInOut(prog(t, it.mv[0], it.mv[1]));
        x = lerp(x, it.mv[2], p); y = lerp(y, it.mv[3], p);
    }
    let sc = it.pop === false ? 1 : 0.6 + 0.4 * easeBack(entree);
    let rot = it.rot || 0;
    const fxT = t - (it.fxFrom ?? at);
    if (it.fx && fxT >= 0) {
        if (it.fx === 'bob') y += Math.sin(fxT * 3) * 10;
        if (it.fx === 'shake') x += Math.sin(fxT * 38) * 7;
        if (it.fx === 'pulse') sc *= 1 + 0.07 * Math.sin(fxT * 6);
        if (it.fx === 'spin') rot += fxT * 2.4;
    }
    g.save(); g.globalAlpha = a; g.translate(x, y); g.rotate(rot); g.scale(sc * (it.flip ? -1 : 1), sc);
    switch (it.k) {
        case 'emoji': texte(it.t, 0, 0, it.s || 90); break;
        case 'text': texte(it.t, 0, 0, it.s || 44, it.c || '#fff', it.w || '700'); break;
        case 'tile': {
            const s = it.s || 100;
            g.shadowColor = 'rgba(0,0,0,.35)'; g.shadowBlur = 18; g.shadowOffsetY = 8;
            g.fillStyle = it.bg || '#10b981'; roundRect(-s / 2, -s / 2, s, s, s * 0.18); g.fill();
            g.shadowColor = 'transparent';
            texte(it.t, 0, 4, it.ts || s * 0.5, it.c || '#fff', '800');
            break;
        }
        case 'card': {
            const w = it.w || 360, h = it.h || 200;
            g.shadowColor = 'rgba(0,0,0,.3)'; g.shadowBlur = 16; g.shadowOffsetY = 6;
            g.fillStyle = it.bg || '#ff6b6b'; roundRect(-w / 2, -h / 2, w, h, 28); g.fill();
            g.shadowColor = 'transparent';
            if (it.e) texte(it.e, 0, -h * 0.12, h * 0.42);
            if (it.t) texte(it.t, 0, it.e ? h * 0.3 : 0, it.ts || 36, it.c || '#fff', '800');
            break;
        }
        case 'timer': {
            const reste = Math.max(0, (it.from ?? 30) - (t - at));
            const bas = reste <= 5;
            const w = it.w || 260, h = it.h || 120;
            g.fillStyle = bas ? '#ef4444' : 'rgba(255,255,255,.18)'; roundRect(-w / 2, -h / 2, w, h, h / 2); g.fill();
            const pulse = bas && reste > 0 ? 1 + 0.06 * Math.sin(t * 14) : 1;
            g.scale(pulse, pulse);
            texte(`⏱ ${Math.ceil(reste)}`, 0, 4, h * 0.55, '#fff', '800');
            break;
        }
        case 'bar': {
            const w = it.w || 500, h = it.h || 34;
            const p = lerp(it.from ?? 0, it.to ?? 1, prog(t, at, at + (it.dur || 3)));
            g.fillStyle = 'rgba(255,255,255,.18)'; roundRect(-w / 2, -h / 2, w, h, h / 2); g.fill();
            if (p > 0) { g.fillStyle = it.bg || '#fbbf24'; roundRect(-w / 2, -h / 2, Math.max(h, w * p), h, h / 2); g.fill(); }
            break;
        }
        case 'counter': {
            const v = Math.round(lerp(it.from ?? 0, it.to ?? 10, easeOut(prog(t, at + (it.delay || 0), at + (it.delay || 0) + (it.dur || 2)))));
            texte(`${it.pre || ''}${v}${it.suf || ''}`, 0, 0, it.s || 90, it.c || '#fbbf24', '800');
            break;
        }
    }
    g.restore();
}

/* ====== Assemblage du jeu ====== */
let JEU = null;
function enregistrerJeu(def) {
    const scenes = [];
    scenes.push({
        id: 'titre', dur: 4, sub: '', voix: `${def.titre}. Voici les règles.`,
        items: [
            { k: 'emoji', t: def.emoji, x: W / 2, y: 250, s: 150 },
            { k: 'text', t: def.titre, x: W / 2, y: 410, s: def.titre.length > 24 ? 66 : 84, at: 0.3 },
            { k: 'text', t: 'Mini-jeu · Les règles en quelques secondes', x: W / 2, y: 520, s: 34, c: '#c4b5fd', w: '500', at: 1 },
        ],
    });
    def.scenes.forEach((s, i) => scenes.push({ id: `s${i + 1}`, ...s }));
    scenes.push({
        id: 'fin', dur: 4, sub: '', voix: 'À vous de jouer !',
        items: [
            { k: 'text', t: 'À vous de jouer !', x: W / 2, y: 300, s: 100 },
            { k: 'text', t: def.titre, x: W / 2, y: 420, s: 44, c: '#c4b5fd', w: '500', at: 0.4 },
            { k: 'confetti', at: 0.2 },
        ],
    });
    let t = 0;
    scenes.forEach((s) => { s.t0 = t; t += s.dur; s.t1 = t; s.voix = s.voix || s.sub; });
    JEU = { ...def, scenes, duree: t };
}

function render(t) {
    fond(t);
    const sc = JEU.scenes.find((s) => t >= s.t0 && t < s.t1) || JEU.scenes[JEU.scenes.length - 1];
    const tl = t - sc.t0, dur = sc.t1 - sc.t0;
    if (sc.label) etiquette(sc.label);
    sc.items.forEach((it) => dessinerItem(it, tl));
    const f = Math.min(prog(tl, 0, 0.3), 1 - prog(tl, dur - 0.3, dur));
    if (f < 1) { g.fillStyle = `rgba(30,27,75,${1 - f})`; g.fillRect(0, 0, W, H); }
    sousTitre(sc.sub, clamp(Math.min(prog(tl, 0.2, 0.6), 1 - prog(tl, dur - 0.4, dur))));
}

/* Données pour build.py : horodatage de chaque phrase lue à voix haute. */
function narration() {
    return JEU.scenes.filter((s) => s.voix).map((s) => ({ at: s.t0 + 0.4, text: s.voix }));
}

let debutLecture = null;
function boucle(ts) {
    if (debutLecture === null) debutLecture = ts;
    render(((ts - debutLecture) / 1000) % JEU.duree);
    requestAnimationFrame(boucle);
}
