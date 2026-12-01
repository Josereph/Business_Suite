@props(['heads' => [], 'rows' => null, 'empty' => 'Sin registros', 'icon' => 'inbox'])
@if ($rows !== null && count($rows) === 0)
    <x-empty-state :icon="$icon" :title="$empty" />
@else
    <div {{ $attributes->merge(['class' => 'card']) }}><div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead><tr>@foreach ($heads as $h)<th scope="col" @class(['text-end' => str_starts_with($h, '>')])>{{ ltrim($h, '>') }}</th>@endforeach</tr></thead>
        <tbody>{{ $slot }}</tbody>
        @isset($foot)<tfoot>{{ $foot }}</tfoot>@endisset
    </table></div></div>
    @if ($rows instanceof \Illuminate\Contracts\Pagination\Paginator)<div class="mt-3 d-print-none">{{ $rows->links() }}</div>@endif
@endif
