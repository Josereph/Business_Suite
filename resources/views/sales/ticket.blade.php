<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <title>Comprobante {{ $sale->displayNumber() }}</title>
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
</head>
<body @if ($autoprint) data-autoprint @endif>
<div class="d-print-none text-center p-3">
    <button type="button" class="btn btn-primary" data-print>Imprimir</button>
    @foreach (['58' => '58 mm', '80' => '80 mm', 'carta' => 'Carta'] as $w => $text)<a @class(['btn', 'btn-outline-secondary', 'active' => $width === (string) $w]) href="{{ route('sales.ticket', [$sale, 'ancho' => $w]) }}">{{ $text }}</a>@endforeach
</div>
<main class="bs-ticket bs-ticket--{{ $width }}">
    <div class="text-center">
        <strong>{{ $company->trade_name }}</strong><br>
        @if ($company->legal_name){{ $company->legal_name }}<br>@endif
        {{ $sale->branch->name }}@if ($sale->branch->address_line) · {{ $sale->branch->address_line }}@endif<br>
        @if ($company->nit)NIT {{ $company->nit }} @endif @if ($company->nrc)NRC {{ $company->nrc }}@endif
    </div>
    <hr>
    Comprobante interno: {{ $sale->displayNumber() }}<br>
    Fecha: {{ $sale->created_at->setTimezone($company->timezone)->format('d/m/Y H:i') }}<br>
    Caja: {{ $sale->pointOfSale->name }} · Atendió: {{ $sale->user->name }}<br>
    Cliente: {{ $sale->customer_name ?? 'Consumidor final' }}@if ($sale->customer_document) ({{ $sale->customer_document }})@endif
    @if ($sale->isVoided())<div class="text-center fw-bold">*** VENTA ANULADA ***</div>@endif
    <hr>
    <table>
        @foreach ($sale->items as $item)
            <tr><td colspan="2">{{ $item->name }}</td></tr>
            <tr><td>{{ (float) $item->quantity }} {{ $item->unit_name }} x @money($item->unit_price)@if (! \App\Core\Money\Dec::isZero($item->discount)) − @money($item->discount)@endif</td><td class="bs-num">@money($item->total)</td></tr>
        @endforeach
    </table>
    <hr>
    <table>
        <tr><td>Subtotal sin IVA</td><td class="bs-num">@money($sale->subtotal)</td></tr>
        <tr><td>IVA</td><td class="bs-num">@money($sale->tax_total)</td></tr>
        <tr class="fw-bold"><td>TOTAL USD</td><td class="bs-num">@money($sale->total)</td></tr>
        @foreach ($sale->payments as $p)<tr><td>{{ $p->paymentMethod->name }}</td><td class="bs-num">@money($p->amount)</td></tr>@endforeach
        @if (! \App\Core\Money\Dec::isZero($sale->change_amount))<tr><td>Cambio</td><td class="bs-num">@money($sale->change_amount)</td></tr>@endif
        @if (! \App\Core\Money\Dec::isZero($sale->credit_amount))<tr><td>Al crédito</td><td class="bs-num">@money($sale->credit_amount)</td></tr>@endif
    </table>
    <hr>
    <div class="text-center">COMPROBANTE INTERNO<br>No es un documento fiscal ni un DTE.<br>Gracias por su compra.</div>
</main>
</body>
</html>
