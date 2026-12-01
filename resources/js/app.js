// BUSINESS SUITE — punto de entrada JavaScript.
// Sin scripts en línea (CSP): el comportamiento se declara con atributos data-*.
// Las peticiones asíncronas usan Fetch API nativa (sin axios).
import 'bootstrap';
import './lines';
import './pos';

// Confirmación de acciones delicadas: <form data-confirm="¿Seguro?">
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    const message = form.dataset.confirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
        return;
    }

    // Protección contra doble envío: <form data-once>
    if (form.hasAttribute('data-once')) {
        if (form.dataset.submitted === '1') {
            event.preventDefault();
            return;
        }
        form.dataset.submitted = '1';
        form.querySelectorAll('button[type="submit"], button:not([type])').forEach((button) => {
            button.classList.add('is-submitting');
            button.setAttribute('aria-busy', 'true');
            if (!button.querySelector('.spinner-border')) {
                const spinner = document.createElement('span');
                spinner.className = 'spinner-border spinner-border-sm ms-2';
                spinner.setAttribute('aria-hidden', 'true');
                button.append(spinner);
            }
        });
    }
});

// Al volver con el botón "atrás", el navegador puede restaurar la página con el formulario bloqueado.
window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-once]').forEach((form) => {
        delete form.dataset.submitted;
        form.querySelectorAll('.is-submitting').forEach((button) => {
            button.classList.remove('is-submitting');
            button.removeAttribute('aria-busy');
            button.querySelector('.spinner-border')?.remove();
        });
    });
});

// Envío automático de selectores (cambio de sucursal, filtros): <select data-autosubmit>
document.addEventListener('change', (event) => {
    const target = event.target;
    if (target instanceof HTMLSelectElement && target.hasAttribute('data-autosubmit') && target.form) {
        target.form.requestSubmit();
    }

    // Selector de sucursales: "todas" oculta la lista.
    if (target instanceof HTMLInputElement && target.hasAttribute('data-branch-all')) {
        const list = target.closest('[data-branch-picker]')?.querySelector('[data-branch-list]');
        if (list) list.hidden = target.checked;
    }
});

// Si una validación del servidor falló dentro de un modal, se reabre ese modal.
document.addEventListener('DOMContentLoaded', () => {
    const invalid = document.querySelector('.modal .is-invalid');
    const modal = invalid?.closest('.modal');
    if (modal) {
        import('bootstrap').then(({ Modal }) => Modal.getOrCreateInstance(modal).show());
    }
});
