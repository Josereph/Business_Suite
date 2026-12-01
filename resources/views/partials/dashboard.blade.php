@php
    $m = fn ($v) => \App\Core\Money\Dec::format((string) $v);
    $d = $dashboard;
    $days = [];
    $byDay = $d['series']->keyBy(fn ($r) => substr((string) $r->day, 0, 10));
    for ($i = 0; $i < 14; $i++) {
        $date = $d['series_from']->copy()->addDays($i);
        $days[] = [$date, (string) ($byDay[$date->toDateString()]->total ?? '0')];
    }
    // Solo para la altura de las barras; los importes se muestran exactos.
    $max = max(array_map(fn ($x) => (float) $x[1], $days)) ?: 1;
@endphp
<div class="row g-3 mb-4">
    @foreach ([['Ventas de hoy', $d['today']['net'], $d['today_change'], 'que ayer', $d['today']['count'].($d['today']['count'] === 1 ? ' venta' : ' ventas')], ['Ventas del mes', $d['month']['net'], $d['month_change'], 'que el mismo tramo del mes pasado', 'Ticket promedio $'.$m($d['month']['average_ticket'])]] as [$l, $v, $c, $vs, $note])
        <div class="col-sm-6 col-xl-3"><div class="bs-stat"><div class="bs-stat__label">{{ $l }}</div><div class="bs-stat__value">${{ $m($v) }}</div><div class="small text-secondary">{{ $note }}</div>@if ($c !== null)<div @class(['small', 'text-success' => ! str_starts_with($c, '-'), 'text-danger' => str_starts_with($c, '-')])>{{ ltrim($c, '-') }} % {{ str_starts_with($c, '-') ? 'menos' : 'más' }} {{ $vs }}</div>@endif</div></div>
    @endforeach
    @if ($d['can_see_costs'])<div class="col-sm-6 col-xl-3"><div class="bs-stat"><div class="bs-stat__label">Utilidad bruta del mes</div><div class="bs-stat__value">${{ $m($d['month']['gross_profit']) }}</div><div class="small text-secondary">Antes de ${{ $m($d['month_expenses']) }} en gastos</div></div></div>@endif
    @can('receivables.view')<div class="col-sm-6 col-xl-3"><div class="bs-stat"><div class="bs-stat__label">Por cobrar</div><div class="bs-stat__value">${{ $m($d['receivables']['open']) }}</div><div class="small text-secondary">Vencido ${{ $m($d['receivables']['overdue']) }}</div></div></div>@endcan
    @can('payables.view')<div class="col-sm-6 col-xl-3"><div class="bs-stat"><div class="bs-stat__label">Por pagar</div><div class="bs-stat__value">${{ $m($d['payables']['open']) }}</div><div class="small text-secondary">Vencido ${{ $m($d['payables']['overdue']) }}</div></div></div>@endcan
    @if ($d['inventory'])<div class="col-sm-6 col-xl-3"><div class="bs-stat"><div class="bs-stat__label">Inventario al costo</div><div class="bs-stat__value">${{ $m($d['inventory']['value']) }}</div></div></div>@endif
</div>
<div class="row g-3 mb-4">
    <div class="col-lg-8"><section class="card h-100"><div class="card-body"><h2 class="h6">Ventas de los últimos 14 días</h2><div class="bs-bars" role="img" aria-label="Ventas por día">@foreach ($days as [$date, $total])<div class="bs-bars__col" title="{{ $date->format('d/m') }}: ${{ $m($total) }}"><div class="bs-bars__bar bs-h-{{ (int) (round((float) $total / $max * 17) * 5) }}"></div>{{ $date->format('d') }}</div>@endforeach</div></div></section></div>
    <div class="col-lg-4"><section class="card h-100"><div class="card-body"><h2 class="h6">Más vendidos del mes</h2>@forelse ($d['top'] as $t)<div class="d-flex justify-content-between border-top py-1"><span>{{ $t->name }}</span><span class="bs-num">${{ $m($t->total) }}</span></div>@empty<p class="text-secondary mb-0">Aún no hay ventas este mes.</p>@endforelse</div></section></div>
    @can('inventory.view')<div class="col-lg-6"><section class="card h-100"><div class="card-body"><h2 class="h6">Hay que reponer</h2>@forelse ($d['low_stock'] as $p)<div class="d-flex justify-content-between border-top py-1"><a href="{{ route('stock.kardex', $p->ulid) }}">{{ $p->name }}</a><span class="bs-num text-danger">{{ (float) $p->quantity }} de {{ (float) $p->min_stock }}</span></div>@empty<p class="text-secondary mb-0">Ningún producto bajo su mínimo.</p>@endforelse</div></section></div>@endcan
    @can('sales.view')<div class="col-lg-6"><section class="card h-100"><div class="card-body"><h2 class="h6">Últimas ventas</h2>@forelse ($d['recent'] as $s)<div class="d-flex justify-content-between border-top py-1"><a href="{{ route('sales.show', $s) }}">{{ $s->displayNumber() }} · {{ $s->customer_name ?? 'Consumidor final' }}</a><span class="bs-num">${{ $m($s->total) }}</span></div>@empty<p class="text-secondary mb-0">Aún no hay ventas. @can('sales.create')<a href="{{ route('pos.terminal') }}">Hacer la primera</a>@endcan</p>@endforelse</div></section></div>@endcan
</div>
