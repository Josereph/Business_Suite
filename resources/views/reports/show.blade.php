@extends('layouts.app')
@section('title', $reports[$report])
@php
    $m = fn ($v) => \App\Core\Money\Dec::format((string) $v);
    $query = array_filter(['from' => $from, 'to' => $to, 'branch' => $branch?->ulid]);
@endphp
@section('content')
<x-page-header :title="$reports[$report]" :subtitle="$report === 'cobrar' || $report === 'inventario' ? 'Situación actual' : 'Del '.\Illuminate\Support\Carbon::parse($from)->format('d/m/Y').' al '.\Illuminate\Support\Carbon::parse($to)->format('d/m/Y')"><x-slot:actions><button class="btn btn-outline-secondary" data-print>Imprimir o PDF</button>@can('reports.export')<a class="btn btn-outline-secondary" href="{{ route('reports.export', ['report' => $report] + $query) }}">Exportar CSV</a>@endcan</x-slot:actions></x-page-header>
<ul class="nav nav-pills mb-3 d-print-none">@foreach ($reports as $k => $t)<li class="nav-item"><a @class(['nav-link py-1 px-2', 'active' => $k === $report]) href="{{ route('reports.show', ['report' => $k] + $query) }}">{{ $t }}</a></li>@endforeach</ul>
<form method="GET" class="bs-filters d-print-none"><x-period :from="$from" :to="$to" /><select name="branch" class="form-select" aria-label="Sucursal"><option value="">Todas las sucursales</option>@foreach ($branches as $b)<option value="{{ $b->ulid }}" @selected($branch?->id === $b->id)>{{ $b->name }}</option>@endforeach</select><button class="btn btn-outline-secondary">Aplicar</button></form>
@if ($report === 'ventas')
    @php $s = $data['summary']; @endphp
    <div class="row g-3 mb-3">@foreach ([['Ventas brutas', $s['total']], ['Devoluciones', $s['returns']], ['Ventas netas', $s['net']], ['Ticket promedio', $s['average_ticket']], ['IVA', $s['tax']], ['Descuentos', $s['discount']], ...($canSeeCosts ? [['Costo de ventas', $s['cost']], ['Utilidad bruta', $s['gross_profit']]] : [])] as [$l, $v])<div class="col-6 col-lg-3"><div class="bs-stat"><div class="bs-stat__label">{{ $l }}</div><div class="bs-stat__value bs-stat__value--text">${{ $m($v) }}</div></div></div>@endforeach</div>
    <x-table :heads="['Día', '>Ventas', '>Total']" :rows="$data['days']" empty="No hubo ventas en el período">@foreach ($data['days'] as $r)<tr><td>{{ \Illuminate\Support\Carbon::parse($r->day)->format('d/m/Y') }}</td><td class="bs-num">{{ $r->n }}</td><td class="bs-num">{{ $m($r->total) }}</td></tr>@endforeach</x-table>
    @if ($data['branches']->count() > 1)<h2 class="h6 mt-4">Por sucursal</h2><x-table :heads="['Sucursal', '>Ventas', '>Total']">@foreach ($data['branches'] as $r)<tr><td>{{ $r->name }}</td><td class="bs-num">{{ $r->n }}</td><td class="bs-num">{{ $m($r->total) }}</td></tr>@endforeach</x-table>@endif
    <p class="small text-secondary mt-3">Ventas no es utilidad. La utilidad bruta es ventas netas sin IVA menos el costo de lo vendido; no descuenta gastos.</p>
@elseif ($report === 'inventario')
    @if ($canSeeCosts)<p>Valor del inventario al costo promedio: <strong>${{ $m($data['valuation']['value']) }}</strong> en {{ $data['valuation']['products'] }} existencias.</p>@endif
    <x-table :heads="['SKU', 'Producto', '>Existencia', '>Mínimo']" :rows="$data['low']" empty="Ningún producto está bajo su mínimo">@foreach ($data['low'] as $r)<tr><td>{{ $r->sku }}</td><td>{{ $r->name }}</td><td class="bs-num">{{ (float) $r->quantity }}</td><td class="bs-num">{{ (float) $r->min_stock }}</td></tr>@endforeach</x-table>
@elseif ($report === 'cobrar')
    <x-table :heads="['Antigüedad', '>Saldo']">@foreach (['current' => 'Al día', 'd1_30' => '1 a 30 días', 'd31_60' => '31 a 60 días', 'd61_90' => '61 a 90 días', 'over_90' => 'Más de 90 días', 'total' => 'Total'] as $k => $t)<tr><td>{{ $t }}</td><td class="bs-num">{{ $m($data[$k]) }}</td></tr>@endforeach</x-table>
@elseif ($report === 'productos')
    <x-table :heads="['SKU', 'Producto', '>Cantidad', '>Total', ...($canSeeCosts ? ['>Sin IVA', '>Costo', '>Utilidad bruta'] : [])]" :rows="$data" empty="No hubo ventas en el período">@foreach ($data as $r)<tr><td>{{ $r->sku }}</td><td>{{ $r->name }}</td><td class="bs-num">{{ (float) $r->quantity }}</td><td class="bs-num">{{ $m($r->total) }}</td>@if ($canSeeCosts)<td class="bs-num">{{ $m($r->base) }}</td><td class="bs-num">{{ $m($r->cost) }}</td><td class="bs-num">{{ $m(\App\Core\Money\Dec::of((string) $r->base)->minus((string) $r->cost)) }}</td>@endif</tr>@endforeach</x-table>
    <p class="small text-secondary mt-3">Antes de devoluciones.</p>
@elseif ($report === 'flujo')
    <x-table :heads="['Concepto', '>Movimientos', '>Entradas', '>Salidas']" :rows="$data" empty="Sin movimientos de dinero">@foreach ($data as $r)<tr><td>{{ \App\Modules\Treasury\Models\FinancialMovement::KINDS[$r->kind] ?? $r->kind }}</td><td class="bs-num">{{ $r->n }}</td><td class="bs-num">{{ $r->direction === 'in' ? $m($r->total) : '' }}</td><td class="bs-num">{{ $r->direction === 'out' ? $m($r->total) : '' }}</td></tr>@endforeach</x-table>
@else
    <x-table :heads="['Nombre', ...($report === 'metodos' ? [] : ['>Operaciones']), '>Total']" :rows="$data" empty="Sin datos en el período">@foreach ($data as $r)<tr><td>{{ $r->name }}</td>@if ($report !== 'metodos')<td class="bs-num">{{ $r->n }}</td>@endif<td class="bs-num">{{ $m($r->total) }}</td></tr>@endforeach</x-table>
@endif
@endsection
