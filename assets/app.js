import './stimulus_bootstrap.js';
import './styles/app.css';

// Application installable (PWA) : le service worker n'est actif qu'en HTTPS ou sur localhost.
if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js').catch(() => {}));
}
