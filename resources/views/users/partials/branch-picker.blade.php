<fieldset class="mb-3" data-branch-picker>
    <legend class="form-label fs-6">Sucursales</legend>
    <div class="form-check form-switch mb-2">
        <input type="hidden" name="all_branches" value="0">
        <input class="form-check-input" type="checkbox" role="switch" id="all-branches-{{ $pickerId ?? 'x' }}" name="all_branches" value="1" @checked($allBranches) data-branch-all>
        <label class="form-check-label" for="all-branches-{{ $pickerId ?? 'x' }}">Todas las sucursales (incluidas las futuras)</label>
    </div>
    <div class="bs-checklist" data-branch-list @if ($allBranches) hidden @endif>
        @foreach ($branches as $b)
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="branches[]" value="{{ $b->id }}" id="br-{{ $pickerId ?? 'x' }}-{{ $b->id }}"
                       @checked(in_array($b->id, array_map('intval', (array) $selectedBranches), true))>
                <label class="form-check-label" for="br-{{ $pickerId ?? 'x' }}-{{ $b->id }}">{{ $b->code }} · {{ $b->name }}</label>
            </div>
        @endforeach
    </div>
    @error('branches')<div class="text-danger small">{{ $message }}</div>@enderror
</fieldset>
