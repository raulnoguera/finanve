<x-layouts.app title="Compartidos">
<div class="mb-4">
    <p class="text-sm text-muted">Gastos que otras personas comparten contigo. Solo ves tu parte; nada más de su familia.</p>
</div>

@if($payGroups->isNotEmpty())
<section class="card rise mb-4 p-5" style="background:linear-gradient(135deg,var(--brand-soft),var(--surface))">
    <p class="text-sm font-bold text-muted">Te toca pagar (vencido y próximos 30 días)</p>
    <p class="num mt-1 text-3xl font-extrabold">{{ $pending->isNotEmpty() ? $pending->join(' + ') : 'Nada por ahora' }}</p>
</section>
<div class="grid gap-3">
    @foreach($payGroups as $g)
        @include('partials._share_card', ['g' => $g, 'mode' => 'pay', 'cur' => $g['debt']->linkedPerson->household->currency()])
    @endforeach
</div>
@endif

@if($collectGroups->isNotEmpty())
<section class="card rise my-4 p-5" style="background:linear-gradient(135deg,var(--brand-soft),var(--surface))">
    <p class="text-sm font-bold text-muted">Te deben (vencido y próximos 30 días)</p>
    <p class="num mt-1 text-3xl font-extrabold text-income">{{ $collect->isNotEmpty() ? $collect->join(' + ') : 'Nada por ahora' }}</p>
</section>
<div class="grid gap-3">
    @foreach($collectGroups as $g)
        @include('partials._share_card', ['g' => $g, 'mode' => 'collect', 'cur' => $g['debt']->linkedPerson->household->currency()])
    @endforeach
</div>
@endif

@if($payGroups->isEmpty() && $collectGroups->isEmpty())
    <div class="card p-8 text-center">
        <x-icon name="share" class="mx-auto size-10 text-brand"/>
        @if($debts->isEmpty())
            <p class="mt-3 font-extrabold">Aún no te han compartido gastos</p>
            <p class="text-sm text-muted">Cuando alguien comparta un gasto contigo, verás aquí cuánto te toca y podrás anotar tus pagos.</p>
        @else
            <p class="mt-3 font-extrabold">Estás al día</p>
            <p class="text-sm text-muted">No tienes nada pendiente.</p>
        @endif
    </div>
@endif

@if($timeline->isNotEmpty())
<details class="card mt-4 p-5">
    <summary class="flex min-h-9 cursor-pointer items-center font-extrabold">Historial de pagos ({{ $timeline->count() }})</summary>
    <ul class="mt-1 divide-y divide-line">
        @foreach($timeline as $x)
            @php
                $td = $x['debt']; $tp = $x['pay'];
                $tw = $td->fixedExpense?->name ?? ($td->transaction?->note ?: ($td->transaction?->category?->fullName() ?? preg_replace('/^Gasto compartido: /', '', (string) $td->note)));
                if ($td->kind === 'owe' && ! $td->transaction) { $tw = $td->getAttribute('person') ?: $tw; }
            @endphp
            <li class="flex items-start justify-between gap-3 py-2.5 text-sm">
                <div class="min-w-0">
                    <p class="truncate font-bold">{{ $tw ?: 'Gasto compartido' }}</p>
                    <p class="text-xs text-muted">{{ $tp->date->translatedFormat('d M Y') }}@if($td->fixed_due) · cuota del {{ $td->fixed_due->translatedFormat('d M Y') }}@endif · {{ $tp->reporter ? ($tp->reported_by === auth()->id() ? 'anotado por ti' : 'anotado por '.$tp->reporter->name) : 'anotado por '.($td->user?->name ?? 'el titular') }}@if($tp->note) · {{ $tp->note }}@endif</p>
                </div>
                <b class="num shrink-0 text-income">{{ \App\Support\Money::format($tp->amount, $td->linkedPerson->household->currency()) }}</b>
            </li>
        @endforeach
    </ul>
</details>
@endif
</x-layouts.app>
