import { Controller } from '@hotwired/stimulus';
import { Idiomorph } from 'idiomorph';

/**
 * Rafraîchit périodiquement un fragment HTML (écran TV, téléphones des joueurs, arbitres).
 *
 * Le serveur numérote chaque état de la partie (en-tête X-Game-Version). Le navigateur renvoie le dernier
 * numéro qu'il connaît : si rien n'a bougé, le serveur répond 204 sans rien rendre.
 *
 * Pour qu'aucun écran ne reste bloqué sur un état périmé, plusieurs filets de sécurité s'ajoutent :
 *  - le numéro de la page rendue par le serveur est connu dès le départ (data-poll-version-value) :
 *    un changement survenu entre l'affichage de la page et le premier tour est bien rattrapé ;
 *  - rafraîchissement immédiat au retour sur l'onglet, au réveil du téléphone, au retour du réseau ;
 *  - resynchronisation complète périodique, sans tenir compte du numéro (rattrape tout oubli) ;
 *  - après une action, un second rafraîchissement de contrôle quelques instants plus tard ;
 *  - une pause (menu ouvert, bouton à confirmer, saisie) ne peut plus bloquer l'écran indéfiniment ;
 *  - bandeau « Connexion perdue » quand le serveur ne répond plus, retour automatique ensuite.
 */
export default class extends Controller {
    static targets = ['content'];
    static values = {
        url: String,
        interval: { type: Number, default: 3000 },
        goneUrl: String,
        heartbeat: Boolean,
        version: { type: Number, default: -1 },
        resync: { type: Number, default: 12000 },
    };

    /** Au-delà, une pause « défensive » (saisie, bouton armé…) est ignorée : l'écran doit se remettre à jour. */
    static MAX_SOFT_PAUSE = 8000;
    /** Au-delà, même un menu laissé ouvert cède la place à une mise à jour. */
    static MAX_HARD_PAUSE = 60000;
    /** Durée maximale d'une requête de rafraîchissement. */
    static REQUEST_TIMEOUT = 6000;
    /** Échecs consécutifs avant d'afficher le bandeau de connexion perdue. */
    static FAILURES_BEFORE_BANNER = 3;

    connect() {
        this.busy = false;
        this.again = false;
        this.forceNext = false;
        this.failures = 0;
        this.version = this.versionValue >= 0 ? this.versionValue : undefined;
        this.lastFullAt = Date.now();
        this.pausedSince = null;
        this.softSince = null;

        this.onRefresh = (event) => this.refresh({ force: Boolean(event?.detail?.force), verify: true });
        this.element.addEventListener('poll:refresh', this.onRefresh);

        // Retour sur l'onglet / réveil du téléphone / réseau retrouvé : on se remet à jour tout de suite.
        this.onWake = () => {
            if (!document.hidden) this.refresh({ force: true });
        };
        document.addEventListener('visibilitychange', this.onWake);
        window.addEventListener('focus', this.onWake);
        window.addEventListener('online', this.onWake);
        window.addEventListener('pageshow', this.onWake);

        this.timer = setInterval(() => this.refresh(), this.intervalValue);

        // Onglet en arrière-plan : on continue de signaler que l'hôte est là (sinon la partie serait fermée).
        if (this.heartbeatValue) {
            this.beat = setInterval(() => document.hidden && fetch(this.urlValue, { credentials: 'same-origin', cache: 'no-store' }).catch(() => {}), 30000);
        }
    }

    disconnect() {
        clearInterval(this.timer);
        clearInterval(this.beat);
        clearTimeout(this.verifyTimer);
        this.element.removeEventListener('poll:refresh', this.onRefresh);
        document.removeEventListener('visibilitychange', this.onWake);
        window.removeEventListener('focus', this.onWake);
        window.removeEventListener('online', this.onWake);
        window.removeEventListener('pageshow', this.onWake);
        this.hideBanner();
    }

    /**
     * Met à jour le DOM « sur place » : seuls les éléments qui changent sont touchés, donc pas de
     * clignotement, pas d'animation rejouée, le défilement et le focus sont conservés.
     */
    morph(html) {
        // Idiomorph ne touche pas à l'élément qui a le focus : un bouton cliqué doit le lâcher pour être mis à jour.
        const active = document.activeElement;
        if (active instanceof HTMLButtonElement && this.contentTarget.contains(active)) active.blur();

        Idiomorph.morph(this.contentTarget, html, {
            morphStyle: 'innerHTML',
            ignoreActiveValue: true,
            callbacks: {
                // Le <canvas> des confettis est dimensionné par JS : on n'y touche pas.
                beforeNodeMorphed: (from) => !(from instanceof HTMLCanvasElement) && !(from instanceof Element && from.hasAttribute('data-morph-skip')),
            },
        });
    }

    /** Pause demandée par l'écran (menu ouvert, bouton armé, glisser-déposer) ou saisie en cours : faut-il attendre ? */
    isPaused() {
        const now = Date.now();

        if (this.element.dataset.paused === '1') {
            this.pausedSince ??= now;
            if (now - this.pausedSince < this.constructor.MAX_HARD_PAUSE) return true;
            delete this.element.dataset.paused; // pause oubliée : on la lève
        }
        this.pausedSince = null;

        const active = document.activeElement;
        if (active && ['INPUT', 'SELECT', 'TEXTAREA'].includes(active.tagName) && this.element.contains(active)) {
            this.softSince ??= now;
            // La valeur saisie est conservée par le morph (ignoreActiveValue) : on ne bloque pas plus de quelques secondes.
            if (now - this.softSince < this.constructor.MAX_SOFT_PAUSE) return true;
        } else {
            this.softSince = null;
        }

        return false;
    }

    async refresh({ force = false, verify = false } = {}) {
        if (this.busy) {
            this.again = true; // une demande arrivée pendant un chargement : on relance juste après
            this.forceNext ||= force;
            return;
        }
        if (document.hidden) return;
        if (this.isPaused()) return;

        // Resynchronisation complète périodique : on ignore le numéro connu et on re-rend tout.
        const full = force || this.version === undefined || Date.now() - this.lastFullAt >= this.resyncValue;

        this.busy = true;
        let ok = false;
        try {
            const url = full || this.version === undefined ? this.urlValue : this.urlValue + (this.urlValue.includes('?') ? '&' : '?') + 'v=' + this.version;
            const response = await fetch(url, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
                // Une requête qui ne revient jamais (Wi-Fi capricieux) bloquerait tous les tours suivants.
                signal: AbortSignal.timeout(this.constructor.REQUEST_TIMEOUT),
            });
            if ((response.status === 410 || response.status === 404) && this.goneUrlValue) {
                window.location.href = this.goneUrlValue;
                return;
            }
            if (response.status === 204) {
                ok = true; // rien de nouveau côté serveur
                return;
            }
            if (!response.ok) return;
            ok = true;

            const version = response.headers.get('X-Game-Version');
            const html = (await response.text()).trim();

            // Une pause est survenue pendant le chargement : on jette la réponse et on ne mémorise rien, le prochain tour recharge.
            if (this.isPaused()) return;

            if (version !== null) this.version = Number(version);
            if (full) this.lastFullAt = Date.now();
            // Le morph est idempotent : s'il n'y a rien à changer il ne touche à rien. En resynchronisation
            // complète on l'applique même si le HTML est identique au précédent (le DOM a pu être modifié localement).
            if (full || html !== this.lastHtml) this.morph(html);
            this.lastHtml = html;
        } catch (e) {
            // Réseau coupé un instant : on réessaiera au prochain tour.
        } finally {
            this.busy = false;
            this.track(ok);
            if (ok && verify) this.scheduleVerification();
            if (this.again) {
                const forced = this.forceNext;
                this.again = false;
                this.forceNext = false;
                this.refresh({ force: forced });
            }
        }
    }

    /** Après une action : un second passage de contrôle (le premier a pu partir avant que le serveur ait fini d'écrire). */
    scheduleVerification() {
        clearTimeout(this.verifyTimer);
        this.verifyTimer = setTimeout(() => this.refresh({ force: true }), 1200);
    }

    // ---- État de la connexion --------------------------------------------

    track(ok) {
        if (ok) {
            this.failures = 0;
            this.hideBanner();
            return;
        }
        if (document.hidden) return;
        if (++this.failures >= this.constructor.FAILURES_BEFORE_BANNER) this.showBanner('Connexion perdue… reconnexion en cours');
    }

    showBanner(message) {
        if (!this.banner) {
            this.banner = document.createElement('div');
            this.banner.className = 'sync-banner';
            this.banner.setAttribute('role', 'status');
            this.banner.setAttribute('aria-live', 'polite');
            document.body.appendChild(this.banner);
        }
        this.banner.textContent = message;
    }

    hideBanner() {
        this.banner?.remove();
        this.banner = null;
    }
}
