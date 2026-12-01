// Terminal de punto de venta. Los importes en pantalla los calcula el SERVIDOR
// (vista previa); aquí solo se arma el carrito. La clave de idempotencia se
// conserva entre reintentos de la misma venta: reintentar nunca la duplica.
import { Modal } from 'bootstrap';
import { attachSearch, el, getJson } from './lines';

const root = document.querySelector('[data-pos]');
if (root) start(root);

function start(app) {
    const urls = JSON.parse(app.dataset.urls);
    const methods = JSON.parse(app.dataset.methods);
    const can = JSON.parse(app.dataset.can);
    const initial = JSON.parse(app.dataset.initial || 'null');
    const token = app.dataset.token;
    const $ = (name) => app.querySelector(`[data-el="${name}"]`);
    const money = (value) => Number(value).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const cents = (value) => Math.round(Number(String(value).replace(/,/g, '') || 0) * 100);

    let cart = [];
    let customer = null;
    let quote = null;
    let held = null;
    let totals = null;
    let key = crypto.randomUUID();
    let busy = false;
    let ticket = 0;
    let timer;
    const payModal = new Modal($('pay-modal'));

    const message = (text, kind = 'danger') => {
        const box = $('message');
        box.className = `alert alert-${kind} py-2`;
        box.textContent = text;
        box.hidden = !text;
    };

    async function send(url, body, method = 'POST') {
        let response;
        try {
            response = await fetch(url, {
                method,
                credentials: 'same-origin',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token },
                body: body ? JSON.stringify(body) : undefined,
            });
        } catch {
            const error = new Error('Sin conexión con el servidor.');
            error.network = true;
            throw error;
        }
        const data = await response.json().catch(() => ({}));
        if (!response.ok) {
            const detail = data.errors ? Object.values(data.errors)[0][0] : data.message;
            const error = new Error(response.status === 419 ? 'Tu sesión expiró. Recarga la página.' : detail || 'El servidor no pudo completar la operación.');
            error.network = response.status >= 500;
            throw error;
        }
        return data.data;
    }

    const payload = () => cart.map((line) => ({ product: line.ulid, presentation: line.presentation, quantity: line.quantity, discount: line.discount }));

    function changed() {

        totals = null;
        paint();
        clearTimeout(timer);
        if (cart.length) timer = setTimeout(refresh, 150);
    }

    async function refresh() {
        const mine = ++ticket;
        try {
            const data = await send(urls.preview, { lines: payload() });
            if (mine !== ticket) return;
            totals = data.totals;
            data.lines.forEach((line, i) => { cart[i].total = line.total; });
            message('');
        } catch (error) {
            if (mine !== ticket) return;
            totals = null;
            message(error.message);
        }
        paintTotals();
    }

    function add(product, quantity = '1', discount = '0') {
        const presentation = product.presentation ?? null;
        const same = cart.find((l) => l.ulid === product.ulid && l.presentation === (presentation?.ulid ?? null));
        if (same) same.quantity = String(Math.round((Number(same.quantity) + Number(quantity)) * 10000) / 10000);
        else {
            cart.push({
                ulid: product.ulid,
                name: product.name,
                sku: product.sku,
                presentations: product.presentations ?? [],
                presentation: presentation?.ulid ?? null,
                quantity: String(quantity),
                discount: String(discount),
                total: null,
            });
        }
        changed();
    }

    function paint() {
        const body = $('lines');
        body.replaceChildren(...cart.map((line, i) => {
            const row = el('tr');
            const name = el('td');
            name.append(el('div', 'fw-semibold', line.name), el('div', 'small text-secondary', line.sku));
            if (line.presentations.length) {
                const select = el('select', 'form-select form-select-sm mt-1');
                select.setAttribute('aria-label', 'Presentación');
                [{ ulid: '', name: 'Unidad' }, ...line.presentations].forEach((p) => {
                    const option = el('option', '', p.name);
                    option.value = p.ulid;
                    option.selected = (line.presentation ?? '') === p.ulid;
                    select.append(option);
                });
                select.addEventListener('change', () => { line.presentation = select.value || null; changed(); });
                name.append(select);
            }
            row.append(name);
            const field = (prop, label) => {
                const cell = el('td');
                const input = el('input', 'form-control form-control-sm text-end');
                input.value = line[prop];
                input.inputMode = 'decimal';
                input.setAttribute('aria-label', `${label} de ${line.name}`);
                input.addEventListener('change', () => { line[prop] = input.value.trim() || '0'; changed(); });
                cell.append(input);
                return cell;
            };
            row.append(field('quantity', 'Cantidad'));
            if (can.discount) row.append(field('discount', 'Descuento'));
            const total = el('td', 'text-end fw-semibold', line.total === null ? '…' : money(line.total));
            total.dataset.total = '';
            const actions = el('td', 'text-end');
            const remove = el('button', 'btn btn-sm btn-outline-danger', '✕');
            remove.type = 'button';
            remove.setAttribute('aria-label', `Quitar ${line.name}`);
            remove.addEventListener('click', () => { cart.splice(i, 1); changed(); $('search').focus(); });
            actions.append(remove);
            row.append(total, actions);
            return row;
        }));
        $('empty').hidden = cart.length > 0;
        paintTotals();
    }

    function paintTotals() {
        [...$('lines').querySelectorAll('[data-total]')].forEach((cell, i) => { cell.textContent = cart[i].total === null ? '…' : money(cart[i].total); });
        ['subtotal', 'tax', 'discount', 'total'].forEach((name) => { $(name).textContent = money(totals ? totals[name] : 0); });
        $('charge').disabled = !totals || busy;
        $('customer-name').textContent = customer ? customer.name : 'Consumidor final';
        $('customer-clear').hidden = !customer;
    }

    function reset() {
        key = crypto.randomUUID(); // única renovación: otra venta, otra operación
        cart = [];
        customer = null;
        quote = null;
        held = null;
        changed();
        message('');
        $('search').focus();
    }

    // ------------------------------------------------------------ Cobro
    function payments() {
        return [...$('payments').querySelectorAll('[data-method]')]
            .map((row) => ({ method: row.dataset.method, amount: row.querySelector('[data-amount]').value.replace(/,/g, '').trim(), reference: row.querySelector('[data-reference]')?.value.trim() || null }))
            .filter((p) => cents(p.amount) > 0);
    }

    function paintChange() {
        if (!totals) return;
        const total = cents(totals.total);
        const paid = payments().reduce((sum, p) => sum + cents(p.amount), 0);
        $('pay-total').textContent = money(totals.total);
        $('change-label').textContent = paid >= total ? 'Cambio' : 'Falta';
        $('change').textContent = money(Math.abs(paid - total) / 100);
        $('credit-note').hidden = paid >= total;
        $('credit-note').textContent = customer?.credit && can.credit
            ? `Quedarán $${money((total - paid) / 100)} al crédito de ${customer.name}.`
            : 'Cobra el total, o selecciona un cliente con crédito.';
    }

    function openPay() {
        if (!totals || busy) return;
        $('payments').replaceChildren(...methods.map((method, i) => {
            const row = el('div', 'row g-2 align-items-center mb-2');
            row.dataset.method = method.ulid;
            const label = el('label', 'col-4 col-form-label', method.name);
            label.htmlFor = `pay-${i}`;
            const amount = el('input', 'form-control form-control-lg text-end');
            amount.id = `pay-${i}`;
            amount.inputMode = 'decimal';
            amount.dataset.amount = '';
            if (i === 0) amount.value = totals.total;
            amount.addEventListener('input', paintChange);
            const holder = el('div', 'col');
            holder.append(amount);
            row.append(label, holder);
            if (method.reference) {
                const reference = el('input', 'form-control');
                reference.placeholder = 'Referencia';
                reference.maxLength = 60;
                reference.setAttribute('aria-label', `Referencia de ${method.name}`);
                reference.dataset.reference = '';
                const side = el('div', 'col-4');
                side.append(reference);
                row.append(side);
            }
            return row;
        }));
        $('pay-error').hidden = true;
        $('override-box').hidden = !can.override;
        paintChange();
        payModal.show();
    }
    $('pay-modal').addEventListener('shown.bs.modal', () => $('payments').querySelector('[data-amount]')?.select());
    $('pay-modal').addEventListener('hidden.bs.modal', () => $('search').focus());

    async function confirmSale() {
        if (busy || !totals) return;
        busy = true;
        $('confirm').disabled = true;
        $('pay-error').hidden = true;
        try {
            const sale = await send(urls.confirm, {
                idempotency_key: key,
                customer: customer?.ulid ?? null,
                quote,
                held,
                lines: payload(),
                payments: payments(),
                credit_override: $('override').checked,
            });
            payModal.hide();
            reset();
            message(`Venta ${sale.number} registrada por $${money(sale.total)}. Cambio: $${money(sale.change)}.`, 'success');
            const link = el('a', 'alert-link ms-2', 'Imprimir comprobante');
            link.href = `${sale.ticket_url}?imprimir=1`;
            link.target = '_blank';
            link.rel = 'noopener';
            $('message').append(link);
        } catch (error) {
            $('pay-error').hidden = false;
            $('pay-error').textContent = error.network
                ? `${error.message} No sabemos si la venta se registró: pulsa Confirmar otra vez; si ya existía, no se duplicará.`
                : error.message;
        } finally {
            busy = false;
            $('confirm').disabled = false;
            paintTotals();
        }
    }

    // ------------------------------------------------------------ En espera
    function load(data) {
        cart = data.cart.map((line) => ({ ...line, presentations: line.presentations ?? [], total: null }));
        customer = data.customer ?? null;
        quote = data.quote ?? null;
        changed();
    }

    async function hold() {
        if (!cart.length) return;
        try {
            const saved = await send(urls.hold, { payload: { lines: payload(), cart, customer, quote } });
            if (held) await send(urls.held.replace('ULID', held), null, 'DELETE').catch(() => {});
            addHeld(saved);
            reset();
            message('Venta puesta en espera.', 'info');
        } catch (error) { message(error.message); }
    }

    function addHeld(item) {
        const button = el('button', 'btn btn-sm btn-outline-secondary me-1 mb-1', item.label);
        button.type = 'button';
        button.addEventListener('click', async () => {
            if (cart.length) { message('Termina o pon en espera la venta actual primero.', 'warning'); return; }
            try {
                const data = await getJson(urls.held.replace('ULID', item.ulid));
                load(data.payload);
                held = item.ulid;
                button.remove();
            } catch (error) { message(error.message); }
        });
        $('held').append(button);
    }

    attachSearch($('search'), urls.search, (p) => [p.presentation ? `${p.name} — ${p.presentation.name}` : p.name, `${p.sku} · $${money((p.presentation ?? p).price)}${p.stock != null ? ` · hay ${Number(p.stock)}` : ''}`], (p) => { add(p); $('search').focus(); });
    if ($('customer-search')) attachSearch($('customer-search'), urls.customers, (c) => [c.name, `${c.document ?? 'Sin documento'}${c.credit ? ` · crédito $${money(c.credit_limit)}, debe $${money(c.balance)}` : ''}`], (c) => { customer = c; paintTotals(); $('search').focus(); });
    $('customer-clear').addEventListener('click', () => { customer = null; paintTotals(); });
    $('charge').addEventListener('click', openPay);
    $('confirm').addEventListener('click', confirmSale);
    $('hold').addEventListener('click', hold);
    $('clear').addEventListener('click', () => { if (cart.length && window.confirm('¿Vaciar la venta actual?')) reset(); });
    JSON.parse(app.dataset.held || '[]').forEach(addHeld);

    document.addEventListener('keydown', (event) => {
        const inPay = $('pay-modal').classList.contains('show');
        const actions = { F2: () => $('search').focus(), F4: () => $('customer-search')?.focus(), F8: hold, F9: openPay };
        if (!inPay && actions[event.key]) { event.preventDefault(); actions[event.key](); }
        if (inPay && event.key === 'Enter' && event.target !== $('confirm')) { event.preventDefault(); confirmSale(); }
    });
    window.addEventListener('beforeunload', (event) => { if (cart.length) event.preventDefault(); });

    if (initial) load(initial);
    else paint();
    $('search').focus();
}
