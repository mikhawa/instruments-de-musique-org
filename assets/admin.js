import './styles/admin.css';

// Pas de pièces jointes dans les textes riches (ADR 0005).
document.addEventListener('trix-file-accept', (event) => {
    event.preventDefault();
});
