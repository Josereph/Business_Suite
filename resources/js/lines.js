// Buscador con lista y editor de líneas de documentos (ajustes, compras, cotizaciones…).
// Todo el texto se inserta con textContent: nunca se interpreta como HTML.

export async function getJson(url) {
    const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!response.ok) throw new Error('No se pudo buscar. Revisa tu conexión.');
    return (await response.json()).data;
}

export function el(tag, className = '', text = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== '') node.textContent = text;
    return node;
}

/** Asocia un buscador a un <input>. describe(item) → [título, detalle]. */
export function attachSearch(input, url, describe, onPick) {
    const list = el('div', 'bs-search-list list-group');
    list.hidden = true;
    input.after(list);
    let items = [];
    let active = 0;
    let timer;
    let ticket = 0;

    const close = () => { list.hidden = true; items = []; };
    const pick = (item) => { input.value = ''; close(); onPick(item); };
    const paint = () => {
        list.replaceChildren(...items.map((item, index) => {
            const [title, detail] = describe(item);
            const button = el('button', `list-group-item list-group-item-action${index === active ? ' active' : ''}`);
            button.type = 'button';
            button.append(el('div', 'fw-semibold', title), el('div', 'small', detail));
            button.addEventListener('mousedown', (event) => { event.preventDefault(); pick(item); });
            return button;
        }));
        if (!items.length) list.append(el('div', 'list-group-item text-secondary', 'Sin resultados'));
        list.hidden = false;
    };
    const search = async () => {
        const term = input.value.trim();
        const mine = ++ticket;
        if (!term) { close(); return []; }
        const found = await getJson(`${url}${url.includes('?') ? '&' : '?'}q=${encodeURIComponent(term)}`);
        if (mine !== ticket) return [];
        items = found;
        active = 0;
        paint();
        return found;
    };

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(() => search().catch(() => close()), 180);
    });
    input.addEventListener('keydown', async (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (items.length) { active = (active + (event.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length; paint(); }
        } else if (event.key === 'Enter') {
            event.preventDefault();
            clearTimeout(timer);
            // El lector escribe y envía Enter de inmediato: se busca el código completo.
            const chosen = items.length ? items[active] : null;
            const term = input.value.trim();
            if (!term) return;
            try {
                const found = await search();
                const exact = found.find((i) => i.presentation || i.barcode === term || i.sku === term.toUpperCase());
                const target = exact ?? chosen ?? (found.length === 1 ? found[0] : null);
                if (target) pick(target);
            } catch { close(); }
        } else if (event.key === 'Escape') close();
    });
    input.addEventListener('blur', () => setTimeout(close, 150));
}

const LABELS = { quantity: 'Cantidad', unit_cost: 'Costo unitario', discount: 'Descuento' };

function lineEditor(root) {
    const fields = root.dataset.fields.split(',');
    const body = root.querySelector('tbody');
    let index = 0;

    const add = (product, values = {}) => {
        const existing = [...body.rows].find((row) => row.dataset.product === product.ulid);
        if (existing) { existing.querySelector('input:not([type=hidden])').select(); return; }
        const row = el('tr');
        row.dataset.product = product.ulid;
        const name = el('td');
        name.append(el('div', 'fw-semibold', product.name), el('div', 'small text-secondary', `${product.sku}${product.stock != null ? ` · hay ${Number(product.stock)}` : ''}`));
        const hidden = el('input');
        hidden.type = 'hidden';
        hidden.name = `lines[${index}][product]`;
        hidden.value = product.ulid;
        name.append(hidden);
        row.append(name);
        fields.forEach((field) => {
            const cell = el('td');
            const input = el('input', 'form-control form-control-sm text-end');
            input.name = `lines[${index}][${field}]`;
            input.inputMode = 'decimal';
            input.setAttribute('aria-label', `${LABELS[field]} de ${product.name}`);
            input.value = values[field] ?? (field === 'quantity' ? '1' : field === 'unit_cost' ? (product.cost ? String(Number(product.cost)) : '') : '0');
            input.required = field !== 'discount';
            cell.append(input);
            row.append(cell);
        });
        const cell = el('td', 'text-end');
        const remove = el('button', 'btn btn-sm btn-outline-danger', '✕');
        remove.type = 'button';
        remove.setAttribute('aria-label', `Quitar ${product.name}`);
        remove.addEventListener('click', () => { row.remove(); root.querySelector('[data-search]').focus(); });
        cell.append(remove);
        row.append(cell);
        body.append(row);
        index += 1;
        row.querySelector('input:not([type=hidden])').select();
    };

    JSON.parse(root.dataset.lines || '[]').forEach((line) => add(line.product, line));
    attachSearch(root.querySelector('[data-search]'), root.dataset.searchUrl, (p) => [p.name, `${p.sku}${p.stock != null ? ` · existencia ${Number(p.stock)}` : ''}`], (p) => add(p));
}

document.querySelectorAll('[data-line-editor]').forEach(lineEditor);

// Selector único (cliente): guarda el ULID en un campo oculto.
document.querySelectorAll('[data-picker]').forEach((root) => {
    const hidden = root.querySelector('input[type=hidden]');
    const input = root.querySelector('[data-search]');
    attachSearch(input, root.dataset.searchUrl, (c) => [c.name, c.document ?? ''], (c) => { hidden.value = c.ulid; input.value = c.name; });
    input.addEventListener('input', () => { hidden.value = ''; });
});

// Campos visibles según un selector: <select data-toggles> y <div data-show-when="valor">
document.querySelectorAll('select[data-toggles]').forEach((select) => {
    const apply = () => select.form.querySelectorAll('[data-show-when]').forEach((node) => { node.hidden = !node.dataset.showWhen.split(',').includes(select.value); });
    select.addEventListener('change', apply);
    apply();
});

document.querySelectorAll('[data-print]').forEach((button) => button.addEventListener('click', () => window.print()));
if (document.body.hasAttribute('data-autoprint')) window.addEventListener('load', () => window.print());
