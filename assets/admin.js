import './styles/admin.css';

// Pas de pièces jointes dans les textes riches (ADR 0005).
document.addEventListener('trix-file-accept', (event) => {
    event.preventDefault();
});

// Confirmation des actions POST (templates/admin/action/post_csrf.html.twig).
// Écoute déléguée en phase de capture : aucun autre écouteur ne peut l'empêcher d'être appelée.
document.addEventListener(
    'submit',
    (event) => {
        const message = event.target.dataset?.confirm;
        if (message && !window.confirm(message)) {
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    },
    true,
);
