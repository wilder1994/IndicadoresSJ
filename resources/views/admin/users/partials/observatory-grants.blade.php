@php
    $selectedGrants = old('observatory_grants', $selectedGrants ?? []);
@endphp
<div>
    <x-input-label value="Observatorio" />
    <p class="mt-1 text-xs text-slate-500">Solo se pueden marcar permisos que la clave API de Zentra incluye.</p>
    <div class="mt-2 grid grid-cols-1 gap-2 md:grid-cols-2">
        @foreach (\App\Support\Observatorio\ObservatoryGrants::LABELS as $grant => $label)
            @php $enabled = in_array($grant, $ceiling, true); @endphp
            <label class="flex items-center gap-2 rounded border border-gray-200 p-2 {{ $enabled ? '' : 'opacity-50' }}">
                <input type="checkbox" name="observatory_grants[]" value="{{ $grant }}" @checked($enabled && in_array($grant, $selectedGrants, true)) @disabled(! $enabled)>
                <span>{{ $label }}</span>
            </label>
        @endforeach
    </div>
    <x-input-error class="mt-2" :messages="$errors->get('observatory_grants')" />
    <x-input-error class="mt-2" :messages="$errors->get('observatory_grants.*')" />
</div>
