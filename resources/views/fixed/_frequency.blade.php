@php
 $fx = $fixed ?? null;
 $cur = $fx?->frequencyKey() ?? 'monthly';
 $uid = $uid ?? 'new';
 $cfg = [
     'f' => old('frequency', $cur),
     'n' => (string) old('installments', $fx?->installments),
     'every' => (string) old('interval_days', $fx && $fx->interval_unit === 'day' ? $fx->interval_count : 21),
     'start' => (string) old('start_date', $fx?->start_date?->toDateString()),
     'duration' => (string) old('duration_months', $fx?->duration_months),
     'mode' => old('amount_mode', $fx?->total_amount ? 'total' : 'per_cuota'),
     'code' => cur(),
 ];
@endphp
<div class="grid gap-2 sm:grid-cols-2 sm:col-span-2" x-data="cuotas({{ \Illuminate\Support\Js::from($cfg) }})">
    <div>
        <label class="label" for="fr-{{ $uid }}">¿Cada cuánto se paga?</label>
        <select id="fr-{{ $uid }}" name="frequency" class="field" x-model="f">
            @foreach(\App\Models\FixedExpense::FREQUENCIES as $k => [$label])
                <option value="{{ $k }}" @selected($cfg['f'] === $k)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label class="label" for="in-{{ $uid }}">¿En cuántas cuotas? <span class="font-medium">(vacío = no termina)</span></label>
        <input id="in-{{ $uid }}" class="field num" name="installments" type="number" min="1" max="120" inputmode="numeric" placeholder="Ej: 5" x-model="n" value="{{ $cfg['n'] }}">
    </div>
    <div x-show="dayOfMonth">
        <label class="label" for="dd-{{ $uid }}">Día en que vence</label>
        <input id="dd-{{ $uid }}" class="field num" name="due_day" type="number" min="1" max="31" inputmode="numeric" :disabled="!dayOfMonth" value="{{ old('due_day', $fx?->due_day ?? 1) }}">
    </div>
    <div x-show="f === 'days'" x-cloak>
        <label class="label" for="id-{{ $uid }}">Cada cuántos días</label>
        <input id="id-{{ $uid }}" class="field num" name="interval_days" type="number" min="1" max="365" inputmode="numeric" :disabled="f !== 'days'" x-model="every" value="{{ $cfg['every'] }}">
    </div>
    <div x-show="!dayOfMonth" x-cloak>
        <label class="label" for="sd-{{ $uid }}">Fecha de la primera cuota</label>
        <input id="sd-{{ $uid }}" class="field" name="start_date" type="date" :disabled="dayOfMonth" x-model="start" value="{{ $cfg['start'] }}">
    </div>
    <div x-show="count >= 2" x-cloak class="sm:col-span-2">
        <label class="label" for="am-{{ $uid }}">El monto que escribiste es…</label>
        <select id="am-{{ $uid }}" name="amount_mode" class="field" :disabled="count < 2" x-model="mode">
            <option value="per_cuota" @selected($cfg['mode'] === 'per_cuota')>El valor de cada cuota</option>
            <option value="total" @selected($cfg['mode'] === 'total')>El total del gasto (se divide entre las cuotas)</option>
        </select>
    </div>
    <p x-show="preview" x-cloak x-text="preview" class="num rounded-lg bg-brand-soft p-3 text-sm font-bold text-brand sm:col-span-2" aria-live="polite"></p>

    <details x-show="f !== 'monthly'" x-cloak class="sm:col-span-2" @if($cfg['duration']) open @endif>
        <summary class="flex min-h-11 cursor-pointer items-center text-sm font-bold text-muted">Repetir por periodos (opcional, ej. cuatrimestres)</summary>
        <div class="grid gap-2 sm:grid-cols-2">
            <div>
                <label class="label" for="du-{{ $uid }}">Duración del periodo (meses)</label>
                <input id="du-{{ $uid }}" class="field num" name="duration_months" type="number" min="1" max="60" inputmode="numeric" :disabled="f === 'monthly'" placeholder="Ej: 4" x-model="duration" value="{{ $cfg['duration'] }}">
            </div>
            <label class="flex min-h-11 items-center gap-2 self-end text-sm font-bold">
                <input type="checkbox" name="repeat_term" value="1" class="size-5" :disabled="f === 'monthly'" @checked(old('repeat_term', $fx?->repeat_months))> Repetir el periodo al terminar
            </label>
            <p class="text-xs text-muted sm:col-span-2">Ejemplo: cuotas <b>cada 21 días</b> durante un periodo de <b>4 meses</b>, que se repite cada cuatrimestre. Si no se repite, deja esto vacío.</p>
        </div>
    </details>
</div>
