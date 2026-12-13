import { Controller } from '@hotwired/stimulus';

/*
 * Bascule du thème clair / sombre (ADR 0006).
 * Le cookie `theme` fait foi au rendu serveur ; ce contrôleur écrit l'attribut data-theme
 * de <html> et le cookie. Aucune requête réseau.
 */
export default class extends Controller {
    connect() {
        // Appelé à chaque visite Turbo : le bouton (dans <body>) est reconnecté et se resynchronise.
        this.synchroniser();
        this.element.hidden = false;
    }

    toggle() {
        const suivant = this.themeEffectif() === 'dark' ? 'light' : 'dark';
        document.documentElement.dataset.theme = suivant;
        document.cookie = 'theme=' + suivant + '; Path=/; Max-Age=31536000; SameSite=Lax'
            + ('https:' === window.location.protocol ? '; Secure' : '');
        this.synchroniser();
    }

    themeEffectif() {
        const pose = document.documentElement.dataset.theme;
        if ('dark' === pose || 'light' === pose) {
            return pose;
        }

        return window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    }

    synchroniser() {
        const sombre = 'dark' === this.themeEffectif();
        this.element.setAttribute('aria-pressed', sombre ? 'true' : 'false');
    }
}
