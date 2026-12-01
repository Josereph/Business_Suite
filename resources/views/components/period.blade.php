@props(['from' => null, 'to' => null])
<label for="p-from" class="visually-hidden">Desde</label>
<input id="p-from" type="date" name="from" value="{{ $from }}" class="form-control">
<label for="p-to" class="visually-hidden">Hasta</label>
<input id="p-to" type="date" name="to" value="{{ $to }}" class="form-control">
