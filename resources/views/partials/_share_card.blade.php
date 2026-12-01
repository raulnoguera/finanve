{{-- Una tarjeta por gasto y persona. $mode: pay (te toca pagar) | collect (te deben, desde Compartidos) | owner (tú compartiste) --}}
@php
 $d = $g['debt']; $next = $g['next']; $f = $g['fixed']; $nd = $next['debt'];
 $fmt = fn ($v) => \App\Support\Money::format($v, $cur);
 $chips = [
     'paid' => ['Pagada', 'bg-brand-soft text-brand'], 'partial' => ['Pago parcial', 'bg-warn/15 text-warn'],
     'pending' => ['Pendiente', 'bg-warn/15 text-warn'], 'overdue' => ['Vencida', 'bg-expense/10 text-expense'], 'later' => ['Más adelante', 'bg-surface text-muted'],
 ];
 $pct = rtrim(rtrim(number_format((float) $d->percent, 2, '.', ''), '0'), '.');
 // Total del gasto del que sale la parte (cuota completa en los gastos fijos)
 $total = (float) $d->percent > 0 ? ($f ? (float) $f->cuotaAmount($next['n'], $next['of']) : round($d->amount / $d->percent * 100, 2)) : null;
 $owner = $d->user?->name ?? $d->linkedPerson?->household?->name ?? 'quien lo compartió';
 $verb = $mode === 'pay' ? 'Ya pagué' : ($mode === 'collect' ? 'Ya me pagó' : 'Ya pagó');
 $action = fn ($debt) => $mode === 'owner' ? route('debts.pay', $debt) : route('shared.pay', $debt->id);
 $multi = $g['rows']->count() > 1;
 $paidRows = $g['rows']->filter(fn ($r) => $r['debt'] && $r['debt']->payments->isNotEmpty());
@endphp
<article class="card p-4" x-data="{ other: false, sending: false }">
    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <p class="font-extrabold">{{ $mode === 'owner' ? $d->getAttribute('person').' · ' : '' }}{{ $g['title'] }}@if($f) <span class="chip ml-1 bg-info/10 align-middle text-info">Gasto fijo</span>@endif</p>
            <p class="text-sm text-muted">
                @if($mode === 'collect') {{ $owner }} te debe esto
                @elseif($total)
                    {{ $mode === 'pay' ? 'Tu parte' : 'Su parte' }}: <b class="num text-ink">{{ $pct }} %</b> de {{ $fmt($total) }}
                    · @if($d->kind === 'shared') {{ $mode === 'pay' ? 'la pagas directo' : 'la paga directo' }} @else {{ $mode === 'pay' ? 'se la devuelves a '.$owner : 'te la devuelve' }} @endif
                    @if($mode === 'pay') · de {{ $owner }} @endif
                @else De {{ $owner }} @endif
            </p>
        </div>
        <span class="chip shrink-0 {{ $chips[$next['state']][1] }}">{{ $chips[$next['state']][0] }}</span>
    </div>

    <div class="mt-3 rounded-xl bg-surface2 p-3">
        <p class="text-xs font-bold uppercase tracking-wide text-muted">{{ $next['state'] === 'overdue' ? 'Pago vencido' : 'Próximo pago' }}</p>
        <p class="num text-2xl font-extrabold {{ $next['state'] === 'overdue' ? 'text-expense' : '' }}">{{ $fmt($next['left']) }}</p>
        <p class="num text-sm"><b>{{ $next['due'] ? $next['due']->translatedFormat('d M Y') : 'Sin fecha límite' }}</b>@if($next['n'] && $next['of']) <span class="text-muted">· Cuota {{ $next['n'] }} de {{ $next['of'] }}</span>@endif</p>
        @if($nd && $nd->paid() > 0)<p class="num text-sm text-muted">Ya abonado {{ $fmt($nd->paid()) }} de {{ $fmt($nd->amount) }}</p>@endif
    </div>

    @if($nd)
        <form method="POST" action="{{ $action($nd) }}" class="mt-3" @submit="sending = true">
            @csrf
            <input type="hidden" name="amount" value="{{ round($next['left'], 2) }}">
            @if($mode === 'owner')<input type="hidden" name="currency" value="{{ base_currency() }}">@endif
            <button class="btn btn-primary w-full" :disabled="sending"><x-icon name="check"/> {{ $verb }} {{ $fmt($next['left']) }}</button>
        </form>
        <button type="button" class="mt-1 min-h-11 w-full text-sm font-bold text-brand" @click="other = !other" :aria-expanded="other">Fue otro monto</button>
        <form x-show="other" x-cloak method="POST" action="{{ $action($nd) }}" class="grid gap-2" @submit="sending = true"
              @if($mode === 'owner') x-data="moneyForm({{ rate() ?? 'null' }})" @endif>
            @csrf
            <label class="label" for="om{{ $nd->id }}">{{ $mode === 'pay' ? '¿Cuánto pagaste?' : '¿Cuánto fue?' }}{{ $mode === 'owner' ? '' : ' ('.$cur.')' }}</label>
            <div class="grid gap-2 {{ $mode === 'owner' ? 'grid-cols-[1fr_auto]' : '' }}">
                <input id="om{{ $nd->id }}" class="field num" name="amount" type="number" step="0.01" min="0.01" inputmode="decimal" required @if($mode === 'owner') x-model="amount" @else max="{{ round($next['left'], 2) }}" @endif>
                @if($mode === 'owner')<x-currency-select model="currency"/>@endif
            </div>
            @if($mode === 'owner')<p class="num text-sm text-muted" x-text="hint"></p>@else<input class="field" name="note" maxlength="140" placeholder="Nota (opcional): transferencia, efectivo…" aria-label="Nota del pago">@endif
            <button class="btn btn-ghost">Anotar este monto</button>
        </form>
    @else
        <p class="mt-2 text-sm text-muted">Esta cuota se podrá marcar cuando se acerque su fecha.</p>
    @endif

    @if(! $multi && $paidRows->isNotEmpty())
        <div class="mt-2 text-xs">@include('partials._share_payments', ['debt' => $paidRows->first()['debt']])</div>
    @endif

    @if($multi)
        <details class="mt-1 text-sm">
            <summary class="flex min-h-11 cursor-pointer items-center font-bold text-brand">Ver todas las cuotas ({{ $g['rows']->count() }})</summary>
            <ol class="num divide-y divide-line rounded-lg bg-surface2 px-3">
                @foreach($g['rows'] as $row)
                    <li class="py-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span>@if($row['n'] && $row['of']){{ $row['n'] }}/{{ $row['of'] }} · @endif{{ $row['due']?->translatedFormat('d M Y') ?? 'Sin fecha' }}</span>
                            <span class="flex items-center gap-2"><b>{{ $fmt($row['amount']) }}</b><span class="chip {{ $chips[$row['state']][1] }}">{{ $chips[$row['state']][0] }}</span></span>
                        </div>
                        @if($row['debt'] && $row['left'] > 0.004 && $row['debt']->id !== $nd?->id)
                            <form method="POST" action="{{ $action($row['debt']) }}" class="text-right" @submit="sending = true">
                                @csrf
                                <input type="hidden" name="amount" value="{{ round($row['left'], 2) }}">
                                @if($mode === 'owner')<input type="hidden" name="currency" value="{{ base_currency() }}">@endif
                                <button class="min-h-9 text-xs font-bold text-brand" :disabled="sending">{{ $verb }} esta</button>
                            </form>
                        @endif
                        @if($row['debt'] && $row['debt']->payments->isNotEmpty())<div class="text-xs">@include('partials._share_payments', ['debt' => $row['debt']])</div>@endif
                    </li>
                @endforeach
            </ol>
        </details>
    @endif

    @if($f && $g['ends'])
        <p class="num mt-1 text-xs text-muted">{{ trim($f->frequencyLabel().' '.($f->termLabel() ?? '')) }} · Última cuota: <b>{{ $g['ends']->translatedFormat('d M Y') }}</b> · {{ $g['count'] }} {{ $g['count'] == 1 ? 'cuota' : 'cuotas' }} en total</p>
    @elseif($f)
        <p class="mt-1 text-xs text-muted">{{ trim($f->frequencyLabel().' '.($f->termLabel() ?? '')) }}</p>
    @endif

    @if($mode === 'owner')
        <div class="mt-1 flex justify-end">
            @if($f && ! $f->trashed())
                <a class="flex min-h-9 items-center text-xs font-bold text-muted hover:text-brand" href="{{ route('fixed.index') }}">Cambiar monto o personas en Gastos fijos</a>
            @else
                <form method="POST" action="{{ route('debts.destroy', $d) }}" onsubmit="return confirm('¿Eliminar este registro?')">@csrf @method('DELETE')<button class="min-h-9 text-xs font-bold text-muted hover:text-expense">Eliminar</button></form>
            @endif
        </div>
    @endif
</article>
