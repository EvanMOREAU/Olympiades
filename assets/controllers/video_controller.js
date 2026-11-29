import { Controller } from '@hotwired/stimulus';
import { isMuted } from '../sound.js';

/**
 * Vidéo des règles sur la télé : lancée / arrêtée par l'arbitre (valeurs `at` et `on` mises à jour par le polling).
 * Le texte de la vidéo est lu à voix haute (Web Speech API), calé sur la lecture.
 */
export default class extends Controller {
    static targets = ['player', 'hint', 'modal'];
    static values = { narration: Array, at: Number, on: Boolean, now: Number, sound: Boolean };

    initialize() {
        // Stimulus appelle les callbacks *ValueChanged avant connect() : l'état doit exister dès l'initialisation.
        this.spoken = new Set();
        this.lastAt = null;
    }

    connect() {
        this.onTime = () => this.speakDue();
        this.onEnd = () => {
            this.stopSpeech();
            if (this.hasModalTarget) this.modalTarget.hidden = true; // fin de la vidéo : on retrouve les règles
        };
        if ('speechSynthesis' in window) window.speechSynthesis.getVoices(); // charge la liste des voix
        this.playerTarget.addEventListener('timeupdate', this.onTime);
        this.playerTarget.addEventListener('ended', this.onEnd);
        // Le navigateur n'autorise la voix qu'après une interaction : un premier clic/touche la débloque.
        this.unlockHandler = () => this.unlockSpeech();
        window.addEventListener('pointerdown', this.unlockHandler);
        window.addEventListener('keydown', this.unlockHandler);
        // Page rechargée en pleine lecture : on ne rejoue que si le lancement vient d'avoir lieu.
        if (this.onValue && this.nowValue - this.atValue < 8) this.start();
        this.lastAt = this.atValue;
    }

    disconnect() {
        this.playerTarget.removeEventListener('timeupdate', this.onTime);
        this.playerTarget.removeEventListener('ended', this.onEnd);
        window.removeEventListener('pointerdown', this.unlockHandler);
        window.removeEventListener('keydown', this.unlockHandler);
        this.stop();
    }

    atValueChanged() {
        this.sync();
    }

    onValueChanged() {
        this.sync();
    }

    sync() {
        if (this.lastAt === null) return; // connexion initiale gérée par connect()
        if (this.atValue === this.lastAt) return;
        this.lastAt = this.atValue;
        if (this.onValue) this.start();
        else this.stop();
    }

    start() {
        const video = this.playerTarget;
        if (this.hasModalTarget) this.modalTarget.hidden = false;
        this.stopSpeech();
        this.spoken.clear();
        video.currentTime = 0;
        if (this.soundValue) {
            // La voix est dans la vidéo : lecture avec le son ; si le navigateur refuse, on joue muet jusqu'au premier clic.
            video.muted = isMuted();
            video.play().catch(() => {
                video.muted = true;
                video.play().catch(() => {});
                this.showHint(true);
            });
            return;
        }
        video.muted = true; // sinon la voix est lue à part (enregistrements ou synthèse)
        video.play().catch(() => {});
        if (navigator.userActivation && !navigator.userActivation.hasBeenActive) this.showHint(true);
    }

    stop() {
        this.playerTarget.pause();
        this.playerTarget.currentTime = 0;
        this.stopSpeech();
    }

    speakDue() {
        if (this.soundValue) return;
        const t = this.playerTarget.currentTime;
        this.narrationValue.forEach((line, index) => {
            if (line.at <= t && !this.spoken.has(index)) {
                this.spoken.add(index);
                this.say(line);
            }
        });
    }

    /** Joue l'enregistrement de la scène s'il existe (`audio`), sinon la meilleure voix de synthèse disponible. */
    say(line) {
        if (isMuted()) return;
        this.stopSpeech();
        if (line.audio) {
            this.clip = new Audio(line.audio);
            this.clip.play().then(() => this.showHint(false)).catch(() => {
                // Lecture refusée : aucun clic sur la page depuis son chargement. On rejoue dès le prochain clic.
                this.pending = line;
                this.showHint(true);
            });
            return;
        }
        if (!('speechSynthesis' in window)) return;
        const utterance = new SpeechSynthesisUtterance(line.text);
        utterance.lang = 'fr-FR';
        const voice = this.bestVoice();
        if (voice) utterance.voice = voice;
        utterance.rate = 1;
        utterance.pitch = 1;
        window.speechSynthesis.speak(utterance);
    }

    /** Les voix « neurales » (Edge : Denise, Henri… ; Chrome : Google français) sonnent bien plus humain que les voix système. */
    bestVoice() {
        const score = (v) => {
            const name = `${v.name} ${v.voiceURI}`.toLowerCase();
            let s = 0;
            if (/natural|neural|online/.test(name)) s += 100;
            if (/google/.test(name)) s += 60;
            if (/premium|enhanced|siri/.test(name)) s += 50;
            if (!v.localService) s += 20;
            if ((v.lang || '').toLowerCase().replace('_', '-') === 'fr-fr') s += 10;
            return s;
        };
        return window.speechSynthesis.getVoices()
            .filter((v) => (v.lang || '').toLowerCase().startsWith('fr'))
            .sort((x, y) => score(y) - score(x))[0] ?? null;
    }
    stopSpeech() {
        if (this.clip) { this.clip.pause(); this.clip = null; }
        if ('speechSynthesis' in window) window.speechSynthesis.cancel();
    }

    showHint(visible) {
        if (this.hasHintTarget) this.hintTarget.hidden = !visible;
    }

    unlockSpeech() {
        if (this.soundValue && this.hasPlayerTarget && !isMuted()) {
            this.playerTarget.muted = false; // un clic suffit à rendre le son à la vidéo en cours
            this.showHint(false);
        }
        this.showHint(false);
        if (this.pending && !this.playerTarget.paused) {
            const line = this.pending;
            this.pending = null;
            this.say(line); // rattrape la scène en cours
        }
        if (!('speechSynthesis' in window)) return;
        const silent = new SpeechSynthesisUtterance(' ');
        silent.volume = 0;
        window.speechSynthesis.speak(silent);
    }
}
