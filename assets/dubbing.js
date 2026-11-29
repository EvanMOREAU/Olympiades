/**
 * Outils du doublage express, partagés par l'écran de l'organisateur et les téléphones des joueurs :
 * plein écran (« stage »), enregistreur de voix, lecture synchronisée scène + voix.
 *
 * - L'enregistrement utilise le micro de l'appareil (MediaRecorder). Le navigateur n'autorise le micro
 *   que sur HTTPS (ou http://localhost) : en production le site est en HTTPS, c'est bon.
 * - Le plein écran est créé dans <body>, hors du fragment rafraîchi par le polling : jamais écrasé par une mise à jour.
 */

/** Le micro est-il utilisable ici ? Renvoie un message d'erreur, ou null. */
export function micProblem() {
    if (!window.isSecureContext) return 'Le micro n\'est autorisé que sur une page sécurisée (https).';
    if (!navigator.mediaDevices?.getUserMedia || typeof MediaRecorder === 'undefined') return 'Ce navigateur ne sait pas enregistrer le micro.';
    return null;
}

/** Construit le plein écran et lance `run(stage)`. Un seul à la fois. */
export function openStage(run) {
    document.querySelector('.dub-overlay')?.dispatchEvent(new CustomEvent('dub:close'));
    const root = document.createElement('div');
    root.className = 'dub-overlay';
    root.innerHTML = `
        <div class="dub-overlay__bar"><div><strong data-t="title"></strong><small data-t="subtitle"></small></div><button type="button" class="dub-overlay__x" aria-label="Fermer">✕</button></div>
        <div class="dub-overlay__stage">
            <video playsinline muted preload="auto"></video>
            <div class="dub-overlay__big" data-t="big"></div>
            <div class="dub-overlay__card" data-t="card" hidden></div>
            <span class="dub-overlay__rec" data-t="rec" hidden>● REC</span>
        </div>
        <div class="dub-overlay__meter" data-t="meter" hidden><i></i></div>
        <p class="dub-overlay__say" data-t="say"></p>
        <div class="dub-overlay__actions" data-t="actions"></div>`;
    document.body.appendChild(root);
    const $ = (name) => root.querySelector(`[data-t="${name}"]`);
    const closers = [];
    let cancelWait = null;

    const stage = {
        root,
        video: root.querySelector('video'),
        closed: false,
        title: (text, sub = '', color = '') => {
            $('title').textContent = text;
            $('subtitle').textContent = sub;
            root.style.setProperty('--team', color || '#ffc94a');
        },
        say: (text) => ($('say').textContent = text),
        big: (text) => ($('big').textContent = text),
        recording: (on) => ($('rec').hidden = !on),
        /**
         * Charge la scène : on la télécharge en entier (quelques Mo) puis on la lit depuis la mémoire, ce qui évite
         * les soucis de lecture en flux (réseau mobile, requêtes par morceaux) de certains téléphones.
         */
        setVideo: async (src) => {
            $('card').hidden = true;
            if (stage.sceneSrc === src) return;
            stage.sceneSrc = src;
            const url = await sceneUrl(src);
            if (stage.closed) return;
            stage.video.src = url;
            await ready(stage.video);
            // Image d'aperçu : la toute première image d'une pub est souvent noire.
            if (!stage.closed && stage.video.duration > 1.5) stage.video.currentTime = 1;
        },
        reset: () => {
            stage.video.pause();
            stage.video.currentTime = stage.video.duration > 1.5 ? 1 : 0;
            stage.big('');
        },
        actions: (list) => {
            const box = $('actions');
            box.replaceChildren();
            for (const item of list) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = `btn btn--lg ${item.primary ? 'btn--gold' : ''}`;
                button.textContent = item.label;
                button.addEventListener('click', () => item.run());
                box.appendChild(button);
            }
        },
        /** Carte de titre plein écran (annonce de l'équipe avant son doublage). */
        card: async (title, sub, color, ms, { kicker = '', emoji = '' } = {}) => {
            const card = $('card');
            card.style.setProperty('--team', color);
            card.replaceChildren();
            const add = (tag, className, text) => {
                const el = document.createElement(tag);
                el.className = className;
                el.textContent = text;
                card.append(el);
            };
            if (kicker) add('small', 'dub-card__kicker', kicker);
            if (emoji) add('b', 'dub-card__emoji', emoji);
            add('strong', 'dub-card__name', title);
            add('span', 'dub-card__sub', sub);
            card.hidden = false;
            card.classList.remove('is-in');
            void card.offsetWidth; // relance l'animation
            card.classList.add('is-in');
            await stage.wait(ms);
            card.hidden = true;
        },
        wait: (ms) => new Promise((resolve) => {
            const timer = setTimeout(resolve, ms);
            cancelWait = () => { clearTimeout(timer); resolve(); };
        }),
        onClose: (fn) => closers.push(fn),
        restart: () => {
            stage.close();
            openStage(run);
        },
        close: () => {
            if (stage.closed) return;
            stage.closed = true;
            cancelWait?.();
            stage.onResolve?.();
            stage.video.pause();
            closers.forEach((fn) => fn());
            root.remove();
            document.removeEventListener('keydown', onKey);
        },
        meter: (level) => {
            $('meter').hidden = false;
            $('meter').firstElementChild.style.width = `${Math.min(100, Math.round(level * 140))}%`;
        },
    };
    const onKey = (e) => e.key === 'Escape' && stage.close();
    document.addEventListener('keydown', onKey);
    root.addEventListener('dub:close', () => stage.close());
    root.querySelector('.dub-overlay__x').addEventListener('click', () => stage.close());
    stage.video.addEventListener('volumechange', () => { stage.video.muted = true; });
    stage.video.addEventListener('error', () => stage.say(`⚠️ Impossible de lire la scène (code ${stage.video.error?.code ?? '?'}). Vérifie ta connexion puis ferme et rouvre.`));

    Promise.resolve(run(stage)).catch((e) => {
        stage.say(`⚠️ ${e.message}`);
        stage.actions([{ label: 'Fermer', run: () => stage.close() }]);
    });
    return stage;
}

const scenes = new Map();

/** Adresse locale (blob) de la scène, téléchargée une seule fois ; à défaut l'adresse du serveur. */
export async function sceneUrl(src) {
    if (!scenes.has(src)) {
        scenes.set(src, fetch(src, { credentials: 'same-origin' })
            .then((r) => (r.ok ? r.blob() : Promise.reject(new Error(`HTTP ${r.status}`))))
            .then((blob) => URL.createObjectURL(blob))
            .catch(() => { scenes.delete(src); return src; }));
    }

    return scenes.get(src);
}

function ready(media) {
    if (media.readyState >= 3) return Promise.resolve();
    return new Promise((resolve) => {
        media.addEventListener('canplay', resolve, { once: true });
        media.addEventListener('error', resolve, { once: true });
        media.load?.();
    });
}

/** Joue la scène (muette) avec la voix enregistrée, calées au même instant. Résolu à la fin ou à la fermeture ; vaut false si le navigateur a refusé de lancer la lecture. */
export async function playTake(stage, { src, audio, endOnVoice = false }) {
    await stage.setVideo(src);
    const video = stage.video;
    video.muted = true;
    const voice = new Audio(audio);
    stage.onClose(() => voice.pause());
    await Promise.all([ready(video), ready(voice)]);
    if (stage.closed) return true;
    video.currentTime = 0;
    voice.currentTime = 0;
    let played = true;
    await new Promise((resolve) => {
        video.onended = resolve;
        // Contrôle avant envoi : on s'arrête quand la voix s'arrête (le joueur a pu terminer avant la fin de la scène).
        if (endOnVoice) voice.onended = resolve;
        stage.onResolve = resolve;
        // Lecture refusée (ex. iPhone sans geste récent) : on n'attend pas la fin, les boutons « Réécouter » prennent le relais.
        Promise.all([video.play(), voice.play()]).catch(() => {
            played = false;
            resolve();
        });
    });
    video.onended = null;
    voice.pause();

    return played;
}

/** Barre de niveau du micro : on voit tout de suite si la voix est captée. */
function levelMeter(stream, stage) {
    const Ctx = window.AudioContext || window.webkitAudioContext;
    if (!Ctx) return { stop() {} };
    const ctx = new Ctx();
    const analyser = ctx.createAnalyser();
    analyser.fftSize = 512;
    ctx.createMediaStreamSource(stream).connect(analyser);
    const data = new Uint8Array(analyser.fftSize);
    let raf;
    const loop = () => {
        analyser.getByteTimeDomainData(data);
        let peak = 0;
        for (const v of data) peak = Math.max(peak, Math.abs(v - 128) / 128);
        stage.meter(peak);
        raf = requestAnimationFrame(loop);
    };
    loop();
    return { stop: () => { cancelAnimationFrame(raf); ctx.close().catch(() => {}); } };
}

/**
 * Enregistreur complet : prêt → compte à rebours → enregistrement pendant que la scène défile → contrôle → envoi.
 *
 * @param {object} options
 * @param {string} options.title    Titre (équipe · joueur)
 * @param {{label: string, src: string}} options.video  Scène à doubler
 * @param {(blob: Blob) => Promise<void>} options.send   Envoie l'enregistrement au serveur (lève une erreur en cas d'échec)
 * @param {() => void} [options.done]  Appelé après un envoi réussi
 */
export function openRecorder({ title, video, send, done }) {
    const problem = micProblem();
    if (problem) throw new Error(problem);

    return openStage(async (stage) => {
        stage.title(title, video.label);
        stage.say('⏳ Chargement de la scène…');
        await stage.setVideo(video.src);
        if (stage.closed) return;
        stage.say('🎤 Autorise le micro si le navigateur le demande…');

        let micStream;
        try {
            micStream = await navigator.mediaDevices.getUserMedia({ audio: true });
        } catch (e) {
            stage.say('⚠️ Micro inaccessible : autorise-le dans les réglages du navigateur, puis réessaie.');
            stage.actions([{ label: 'Réessayer', run: () => { stage.close(); openRecorder({ title, video, send, done }); } }, { label: 'Fermer', run: () => stage.close() }]);
            return;
        }
        stage.onClose(() => micStream.getTracks().forEach((t) => t.stop()));
        const meter = levelMeter(micStream, stage);
        stage.onClose(() => meter.stop());

        const ready = () => {
            stage.reset();
            stage.say('Regarde la scène (sans le son) autant de fois que tu veux pour trouver des idées, puis lance l\'enregistrement : elle redémarre 3 secondes plus tard et tu parles par-dessus.');
            stage.actions([
                { label: '▶ Revoir la scène', run: () => preview() },
                { label: '🎬 Lancer l\'enregistrement', primary: true, run: () => start() },
                { label: 'Annuler', run: () => stage.close() },
            ]);
        };

        // Aperçu libre avant d'enregistrer : la scène, toujours sans le son d'origine (ta voix le remplace).
        const preview = async () => {
            const v = stage.video;
            if (!v.paused) {
                v.pause();
                return;
            }
            v.muted = true;
            v.currentTime = 0;
            await v.play().catch((e) => stage.say(`⚠️ Impossible de lancer la scène (${e.name}, état ${v.readyState}).`));
        };

        const start = async () => {
            stage.video.pause();
            stage.actions([]);
            const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/ogg;codecs=opus', 'audio/mp4'].find((m) => MediaRecorder.isTypeSupported(m));
            const recorder = new MediaRecorder(micStream, mime ? { mimeType: mime, audioBitsPerSecond: 48000 } : undefined);
            const chunks = [];
            recorder.ondataavailable = (e) => e.data.size > 0 && chunks.push(e.data);
            const stopped = new Promise((resolve) => (recorder.onstop = resolve));

            for (const n of [3, 2, 1]) {
                stage.big(String(n));
                await stage.wait(1000);
                if (stage.closed) return;
            }
            stage.big('');
            stage.say('🔴 Enregistrement… parle !');
            stage.recording(true);
            recorder.start();
            const videoEl = stage.video;
            videoEl.muted = true; // on double une scène muette : seule ta voix sera gardée
            videoEl.currentTime = 0;
            videoEl.onended = () => recorder.state === 'recording' && recorder.stop();
            let played = true;
            await videoEl.play().catch(() => { played = false; });
            if (!played) stage.say('🔴 Enregistrement… la scène ne démarre pas : touche l\'image pour la lancer.');
            videoEl.onclick = () => videoEl.play().catch(() => {});
            stage.actions([{ label: '⏹ Terminer', run: () => recorder.state === 'recording' && recorder.stop() }]);

            await stopped;
            stage.recording(false);
            videoEl.onended = null;
            videoEl.onclick = null;
            videoEl.pause();
            if (stage.closed) return;
            review(new Blob(chunks, { type: recorder.mimeType || mime || 'audio/webm' }));
        };

        const review = (blob) => {
            const url = URL.createObjectURL(blob);
            stage.onClose(() => URL.revokeObjectURL(url));
            stage.say('Écoute le résultat : scène + ta voix.');
            // Les boutons sont disponibles dès le début de l'écoute : inutile d'attendre la fin de la scène.
            const play = async () => {
                stage.actions([
                    { label: '✅ Garder ce doublage', primary: true, run: () => keep(blob) },
                    { label: '↺ Réécouter', run: () => { stage.onResolve?.(); play(); } },
                    { label: '🔁 Refaire', run: () => { stage.onResolve?.(); ready(); } },
                    { label: 'Annuler', run: () => stage.close() },
                ]);
                await playTake(stage, { src: video.src, audio: url, endOnVoice: true });
            };
            play();
        };

        const keep = async (blob) => {
            stage.actions([]);
            stage.say('Envoi de l\'enregistrement…');
            try {
                await send(blob);
                stage.close();
                done?.();
            } catch (e) {
                stage.say(`⚠️ ${e.message}`);
                stage.actions([{ label: 'Réessayer l\'envoi', primary: true, run: () => keep(blob) }, { label: 'Annuler', run: () => stage.close() }]);
            }
        };

        ready();
    });
}

/** Extension de fichier correspondant au type d'un enregistrement. */
export function extensionFor(blob) {
    return blob.type.includes('ogg') ? 'ogg' : blob.type.includes('mp4') ? 'm4a' : 'webm';
}
