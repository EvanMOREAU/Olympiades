import { Controller } from '@hotwired/stimulus';

/**
 * Panel de mise à jour (/admin/mise-a-jour) : vérifie les nouveautés sur GitHub, lance la mise à jour
 * (exécutée côté serveur par `app:update`) et suit son avancement étape par étape.
 */
export default class extends Controller {
    static targets = ['repo', 'current', 'remote', 'alerts', 'news', 'commits', 'confirmBox', 'confirm', 'confirmText',
        'checkButton', 'launchButton', 'info', 'progress', 'result', 'steps', 'log', 'logBox', 'toast'];
    static values = { checkUrl: String, stateUrl: String, launchUrl: String, csrf: String, running: Boolean, initial: Object };

    static ICONS = { pending: '⏳', running: '⚙️', done: '✅', failed: '❌', skipped: '⏭' };

    connect() {
        this.status = this.initialValue.status;
        this.activeGames = this.initialValue.active_games ?? 0;
        this.run = { state: this.runningValue ? 'running' : 'idle' };
        this.renderStatus();
        this.poll();
    }

    disconnect() {
        clearTimeout(this.timer);
    }

    // ---- Actions ------------------------------------------------------------------

    async check() {
        this.checkButtonTarget.disabled = true;
        this.infoTarget.textContent = 'Interrogation de GitHub…';
        try {
            const json = await this.post(this.checkUrlValue);
            this.status = json.status;
            this.activeGames = json.active_games;
            this.renderStatus();
            this.infoTarget.textContent = this.status.error ? '' : `Dernière vérification : ${new Date().toLocaleTimeString('fr-FR')}`;
        } catch (e) {
            this.infoTarget.textContent = '';
            this.toast(e.message);
        } finally {
            this.checkButtonTarget.disabled = false;
        }
    }

    async launch() {
        this.launchButtonTarget.disabled = true;
        try {
            await this.post(this.launchUrlValue, { confirm: this.confirmTarget.checked ? '1' : '0' });
            this.run = { state: 'running' };
            this.progressTarget.hidden = false;
            this.stepsTarget.replaceChildren();
            this.resultTarget.textContent = 'Démarrage de la mise à jour…';
            this.logTarget.textContent = '';
            this.renderStatus();
            this.poll();
        } catch (e) {
            this.toast(e.message);
            this.renderStatus();
        }
    }

    // ---- Suivi de la mise à jour ----------------------------------------------------

    async poll() {
        clearTimeout(this.timer);
        try {
            const response = await fetch(this.stateUrlValue, { credentials: 'same-origin', cache: 'no-store', headers: { 'X-Requested-With': 'XMLHttpRequest' }, signal: AbortSignal.timeout(8000) });
            if (response.status === 401) return window.location.reload();
            const json = await response.json();
            const previous = this.run.state;
            this.run = json.run;
            this.renderRun(json.log);
            this.renderStatus();
            if (previous === 'running' && this.run.state === 'success') {
                // Le site a changé : on recharge la page pour repartir sur la nouvelle version.
                this.timer = setTimeout(() => window.location.reload(), 3000);
                return;
            }
        } catch (e) {
            if (this.run.state === 'running') this.resultTarget.textContent = 'Reconnexion au serveur… (il redémarre peut-être)';
        }
        if (this.run.state === 'running') this.timer = setTimeout(() => this.poll(), 1500);
    }

    // ---- Affichage ----------------------------------------------------------------------

    renderStatus() {
        const s = this.status;
        const running = this.run.state === 'running';

        const link = document.createElement('a');
        link.href = s.repositoryUrl.replace(/\.git$/, '');
        link.textContent = s.repositoryUrl.replace(/^https?:\/\//, '').replace(/\.git$/, '');
        link.target = '_blank';
        link.rel = 'noopener';
        this.repoTarget.replaceChildren(link, ` · branche ${s.branch}`);
        this.currentTarget.textContent = s.current ? this.describe(s.current) : '—';
        this.remoteTarget.textContent = s.remote ? this.describe(s.remote) : '— (clique sur « Vérifier les mises à jour »)';

        const alerts = [];
        if (s.error) alerts.push(['error', s.error]);
        if (s.repository && s.currentBranch !== s.branch) alerts.push(['error', `Le site est sur la branche « ${s.currentBranch} » au lieu de « ${s.branch} ».`]);
        if (s.dirty.length) alerts.push(['error', `Fichiers modifiés à la main (la mise à jour ne les écrasera jamais) : ${s.dirty.slice(0, 6).join(', ')}.`]);
        if (s.ahead > 0) alerts.push(['error', `Le site contient ${s.ahead} modification(s) absente(s) de GitHub : mise à jour impossible sans conflit.`]);
        if (s.remote && s.behind === 0 && !alerts.length) alerts.push(['ok', 'Le site est à jour ✅']);
        this.alertsTarget.replaceChildren(...alerts.map(([kind, text]) => {
            const p = document.createElement('p');
            p.className = `upd-alert upd-alert--${kind}`;
            p.textContent = text;
            return p;
        }));

        this.newsTarget.hidden = s.commits.length === 0;
        this.commitsTarget.replaceChildren(...s.commits.map((c) => {
            const li = document.createElement('li');
            const code = document.createElement('code');
            code.textContent = c.short;
            li.append(code, ` ${c.subject} `);
            const small = document.createElement('small');
            small.textContent = `— ${c.author}, ${this.date(c.date)}`;
            li.append(small);
            return li;
        }));

        const blocked = !s.repository || s.error || s.currentBranch !== s.branch || s.dirty.length > 0 || s.ahead > 0;
        const needConfirm = this.activeGames > 0 && s.behind > 0 && !blocked;
        this.confirmBoxTarget.hidden = !needConfirm;
        this.confirmTextTarget.textContent = `${this.activeGames} partie${this.activeGames > 1 ? 's sont' : ' est'} en cours : je confirme que la mise à jour peut les interrompre quelques instants (les écrans se reconnectent tout seuls).`;
        this.launchButtonTarget.disabled = running || blocked || s.behind === 0 || (needConfirm && !this.confirmTarget.checked);
        this.launchButtonTarget.textContent = s.behind > 0 ? `⬇️ Mettre à jour (${s.behind} nouveauté${s.behind > 1 ? 's' : ''})` : '⬇️ Mettre à jour maintenant';
        this.checkButtonTarget.disabled = running;
    }

    /** Case « je confirme » cochée / décochée : met le bouton à jour. */
    confirmChanged() {
        this.renderStatus();
    }

    renderRun(log) {
        const run = this.run;
        this.progressTarget.hidden = run.state === 'idle';
        const messages = {
            running: '⚙️ Mise à jour en cours… ne ferme pas cette page (tu peux, ça continue sans elle).',
            success: `✅ ${run.message ?? 'Mise à jour terminée.'}`,
            failed: `❌ Échec : ${run.error ?? 'erreur inconnue'}`,
        };
        this.resultTarget.textContent = messages[run.state] ?? '';
        this.resultTarget.className = `upd-result upd-result--${run.state}`;
        this.stepsTarget.replaceChildren(...(run.steps ?? []).map((step) => {
            const li = document.createElement('li');
            li.className = `is-${step.status}`;
            li.textContent = `${this.constructor.ICONS[step.status] ?? '•'} ${step.label}`;
            if (step.detail) {
                const small = document.createElement('small');
                small.textContent = ` — ${step.detail}`;
                li.append(small);
            }
            return li;
        }));
        if (typeof log === 'string') {
            this.logTarget.textContent = log;
            this.logTarget.scrollTop = this.logTarget.scrollHeight;
        }
    }

    describe(commit) {
        return `${commit.short} · ${commit.subject} (${this.date(commit.date)})`;
    }

    date(iso) {
        return new Date(iso).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
    }

    async post(url, data = {}) {
        const body = new FormData();
        Object.entries(data).forEach(([k, v]) => body.append(k, v));
        const response = await fetch(url, {
            method: 'POST',
            headers: { 'X-CSRF-Token': this.csrfValue, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
            body,
            signal: AbortSignal.timeout(120000),
        });
        if (response.status === 401) window.location.reload();
        const json = await response.json().catch(() => ({ ok: false, error: 'Réponse inattendue du serveur.' }));
        if (!json.ok) throw new Error(json.error || 'Action impossible.');
        return json;
    }

    toast(message) {
        this.toastTarget.textContent = message;
        this.toastTarget.hidden = false;
        clearTimeout(this.toastTimer);
        this.toastTimer = setTimeout(() => (this.toastTarget.hidden = true), 5000);
    }
}
