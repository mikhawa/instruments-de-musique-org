import { Controller } from '@hotwired/stimulus';

/*
 * Navigation repliable en mobile (ADR 0006). Sans JavaScript, le panneau reste affiché :
 * le bouton n'apparaît et le repli (data-nav-ready) ne s'active qu'une fois le contrôleur connecté.
 */
export default class extends Controller {
    static targets = ['toggle', 'panel'];

    connect() {
        this.element.dataset.navReady = '';
        this.toggleTarget.hidden = false;
        this.fermer();
        this.surEchap = (e) => {
            if ('Escape' === e.key && 'true' === this.toggleTarget.getAttribute('aria-expanded')) {
                this.fermer();
                this.toggleTarget.focus();
            }
        };
        document.addEventListener('keydown', this.surEchap);
    }

    disconnect() {
        document.removeEventListener('keydown', this.surEchap);
        delete this.element.dataset.navReady;
    }

    toggle() {
        'true' === this.toggleTarget.getAttribute('aria-expanded') ? this.fermer() : this.ouvrir();
    }

    ouvrir() {
        this.element.dataset.navOpen = '';
        this.toggleTarget.setAttribute('aria-expanded', 'true');
    }

    fermer() {
        delete this.element.dataset.navOpen;
        this.toggleTarget.setAttribute('aria-expanded', 'false');
    }
}
