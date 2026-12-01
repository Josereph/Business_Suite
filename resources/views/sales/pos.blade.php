@extends('layouts.app')
@section('title', 'Punto de venta')
@php
    $config = [
        'urls' => ['search' => route('products.search'), 'customers' => route('customers.search'), 'preview' => route('pos.preview'), 'confirm' => route('pos.confirm'), 'hold' => route('pos.hold'), 'held' => route('pos.held', 'ULID')],
        'methods' => $methods->map(fn ($m) => ['ulid' => $m->ulid, 'name' => $m->name, 'kind' => $m->kind, 'reference' => $m->requires_reference])->values(),
        'can' => ['discount' => $canDiscount, 'credit' => $canCredit, 'override' => auth()->user()->can('sales.credit.override')],
        'held' => $held->map(fn ($h) => ['ulid' => $h->ulid, 'label' => $h->label])->values(),
        'initial' => $quote ? [
            'quote' => $quote->ulid,
            'customer' => null,
            'cart' => $quote->items->map(fn ($i) => ['ulid' => $i->product->ulid, 'name' => $i->name, 'sku' => $i->product->sku, 'presentation' => null, 'quantity' => (string) (float) $i->quantity, 'discount' => $i->discount])->values(),
        ] : null,
    ];
@endphp

@section('content')
<div data-pos data-token="{{ csrf_token() }}" data-urls="{{ json_encode($config['urls']) }}" data-methods="{{ $config['methods']->toJson() }}" data-can="{{ json_encode($config['can']) }}" data-held="{{ $config['held']->toJson() }}" data-initial="{{ json_encode($config['initial']) }}">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h1 class="h4 mb-0">Punto de venta <small class="text-secondary fs-6">{{ $session->pointOfSale->name }} · turno #{{ $session->number }}</small></h1>
        <span class="bs-pos__keys"><kbd>F2</kbd> buscar <kbd>F4</kbd> cliente <kbd>F8</kbd> en espera <kbd>F9</kbd> cobrar</span>
    </div>
    @if ($quote)<div class="alert alert-info py-2">Vendiendo la cotización #{{ $quote->number }}. Los precios se recalculan con el catálogo vigente.</div>@endif
    <div data-el="message" hidden role="status" aria-live="polite"></div>
    <div data-el="held" class="mb-2"></div>

    <div class="bs-pos">
        <section class="card"><div class="card-body">
            <div class="position-relative mb-3">
                <label for="pos-search" class="visually-hidden">Buscar producto</label>
                <input id="pos-search" data-el="search" type="search" class="form-control form-control-lg" autocomplete="off" placeholder="Escanea o busca un producto">
            </div>
            <div class="table-responsive"><table class="table align-middle">
                <thead><tr><th scope="col">Producto</th><th scope="col" class="bs-col-num text-end">Cantidad</th>@if ($canDiscount)<th scope="col" class="bs-col-num text-end">Descuento $</th>@endif<th scope="col" class="text-end">Total</th><th scope="col"><span class="visually-hidden">Quitar</span></th></tr></thead>
                <tbody data-el="lines"></tbody>
            </table></div>
            <p data-el="empty" class="text-center text-secondary py-5 mb-0"><i class="bi bi-upc-scan fs-1 d-block" aria-hidden="true"></i>Escanea el primer producto para empezar.</p>
        </div></section>

        <aside class="bs-pos__side">
            <section class="card mb-3"><div class="card-body">
                <div class="small text-secondary">Cliente</div>
                <div class="d-flex justify-content-between align-items-center mb-2"><strong data-el="customer-name">Consumidor final</strong><button type="button" class="btn btn-sm btn-link" data-el="customer-clear" hidden>Quitar</button></div>
                @can('customers.view')
                    <div class="position-relative"><label for="pos-customer" class="visually-hidden">Buscar cliente</label><input id="pos-customer" data-el="customer-search" type="search" class="form-control" autocomplete="off" placeholder="Buscar cliente"></div>
                @endcan
            </div></section>
            <section class="card"><div class="card-body">
                <dl class="bs-dl mb-2">
                    <dt>Subtotal sin IVA</dt><dd class="bs-num" data-el="subtotal">0.00</dd>
                    <dt>IVA</dt><dd class="bs-num" data-el="tax">0.00</dd>
                    <dt>Descuento</dt><dd class="bs-num" data-el="discount">0.00</dd>
                </dl>
                <div class="text-secondary small">Total</div>
                <div class="bs-pos__total mb-3">$<span data-el="total" aria-live="polite">0.00</span></div>
                <button type="button" class="btn btn-primary btn-lg w-100 mb-2" data-el="charge" disabled>Cobrar (F9)</button>
                <div class="d-flex gap-2"><button type="button" class="btn btn-outline-secondary flex-fill" data-el="hold">En espera</button><button type="button" class="btn btn-outline-danger flex-fill" data-el="clear">Vaciar</button></div>
            </div></section>
        </aside>
    </div>

    <div class="modal fade" data-el="pay-modal" tabindex="-1" aria-labelledby="pay-title" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
        <div class="modal-header"><h2 class="modal-title h5" id="pay-title">Cobrar</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
        <div class="modal-body">
            <div class="bs-pos__total mb-3">$<span data-el="pay-total">0.00</span></div>
            <div data-el="payments"></div>
            <div class="d-flex justify-content-between align-items-center border-top pt-3"><span data-el="change-label">Cambio</span><span class="bs-pos__change">$<span data-el="change">0.00</span></span></div>
            <p class="text-secondary mb-0" data-el="credit-note" hidden></p>
            <div class="form-check mt-2" data-el="override-box" hidden><input class="form-check-input" type="checkbox" id="pos-override" data-el="override"><label class="form-check-label" for="pos-override">Autorizo exceder el límite de crédito</label></div>
            <div class="alert alert-danger mt-3 mb-0" role="alert" data-el="pay-error" hidden></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-link" data-bs-dismiss="modal">Seguir vendiendo</button><button type="button" class="btn btn-primary btn-lg" data-el="confirm">Confirmar venta (Enter)</button></div>
    </div></div></div>
</div>
@endsection
