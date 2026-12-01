{{-- Pagos anotados en una cuota: quién lo anotó y, para el titular, cómo deshacerlo. --}}
<ul class="num mt-1 grid gap-0.5">
    @foreach($debt->payments as $pm)
        <li class="flex flex-wrap items-center justify-between gap-x-3 text-muted">
            <span>Pagado {{ \App\Support\Money::format($pm->amount, $cur) }} el {{ $pm->date->translatedFormat('d M') }}@if($pm->reporter) · {{ $mode !== 'owner' && $pm->reported_by === auth()->id() ? 'anotado por ti' : 'reportado por '.$pm->reporter->name }}@endif</span>
            @if($mode === 'owner')
                <form method="POST" action="{{ route('debts.unpay', [$debt, $pm]) }}" onsubmit="return confirm('¿Deshacer este pago?')">@csrf @method('DELETE')<button class="min-h-9 font-bold text-brand">Deshacer</button></form>
            @endif
        </li>
    @endforeach
</ul>
