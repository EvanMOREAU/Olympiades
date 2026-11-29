/* Olympiades des 104 ans — scripts légers, sans dépendance */

// ── Rafraîchissement en direct : remplace le contenu de #panel dès qu'il change côté serveur
const live = document.querySelector('[data-live-url]');
if (live) {
    const url = live.dataset.liveUrl;
    const every = Number(live.dataset.liveEvery || 2500);
    let last = null;
    let busy = false;

    const refresh = async () => {
        if (busy || document.hidden) return;
        busy = true;
        try {
            const response = await fetch(url, { cache: 'no-store', headers: { 'X-Requested-With': 'fetch' } });
            if (response.status === 410) {
                window.location.reload(); // joueur retiré de la partie
                return;
            }
            if (response.ok) {
                const html = (await response.text()).trim();
                if (html !== last) {
                    last = html;
                    live.innerHTML = html;
                }
            }
        } catch (e) {
            /* réseau instable : on réessaiera au prochain tour */
        } finally {
            busy = false;
        }
    };

    setInterval(refresh, every);
    document.addEventListener('visibilitychange', refresh);
}

// ── Code de partie : toujours en majuscules
document.querySelectorAll('.input--code').forEach((input) => {
    input.addEventListener('input', () => {
        input.value = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    });
});

// ── Apparition au scroll
const reveals = document.querySelectorAll('.reveal');
if ('IntersectionObserver' in window && reveals.length) {
    const io = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (entry.isIntersecting) {
                entry.target.classList.add('is-visible');
                io.unobserve(entry.target);
            }
        });
    }, { threshold: 0.15 });
    reveals.forEach((el) => io.observe(el));
} else {
    reveals.forEach((el) => el.classList.add('is-visible'));
}

// ── Confettis de la page d'accueil
const confetti = document.querySelector('[data-confetti]');
if (confetti && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const colors = ['#ffc93c', '#ff4d6d', '#2de2e6', '#8b5cff', '#ff9f1c'];
    for (let i = 0; i < 36; i++) {
        const piece = document.createElement('i');
        piece.style.setProperty('--x', `${Math.random() * 100}%`);
        piece.style.setProperty('--d', `${8 + Math.random() * 10}s`);
        piece.style.setProperty('--delay', `${-Math.random() * 18}s`);
        piece.style.setProperty('--s', `${6 + Math.random() * 8}px`);
        piece.style.setProperty('--r', `${Math.random() * 360}deg`);
        piece.style.setProperty('--c', colors[i % colors.length]);
        confetti.appendChild(piece);
    }
}
