<?php

namespace App\Support;

use App\Models\Debt;
use Illuminate\Support\Collection;

/**
 * Ordena las partes compartidas para mostrarlas de forma simple:
 * una tarjeta por gasto y persona, y dentro de ella cada cuota una sola vez.
 */
class ShareBoard
{
    /** Lo vencido más lo que vence dentro de estos días es lo que toca pagar "ahora". */
    public const SOON_DAYS = 30;

    public static function isNow(Debt $d): bool
    {
        $due = $d->fixed_due ?? $d->due_date;

        return ! $due || $due->lte(today()->addDays(self::SOON_DAYS));
    }

    /** Total pendiente que toca ahora (no suma las cuotas lejanas). */
    public static function dueNow(Collection $debts): float
    {
        return round((float) $debts->filter(fn (Debt $d) => $d->remaining() > 0.004 && self::isNow($d))->sum(fn (Debt $d) => $d->remaining()), 2);
    }

    /** Tarjetas con algo por pagar, de la más urgente a la más lejana. */
    public static function groups(Collection $debts): Collection
    {
        return $debts->groupBy(fn (Debt $d) => $d->fixed_expense_id ? 'f'.$d->fixed_expense_id.'-'.$d->person_id : 'd'.$d->id)
            ->map(fn (Collection $g) => self::group($g))
            ->filter(fn (array $g) => $g['next'] !== null)
            ->sortBy(fn (array $g) => $g['next']['due']?->toDateString() ?? '9999')
            ->values();
    }

    private static function group(Collection $debts): array
    {
        $first = $debts->sortByDesc('id')->first();   // el más reciente refleja el porcentaje vigente
        $f = $first->fixed_expense_id ? $first->fixedExpense : null;
        $live = $f && ! $f->trashed() && $f->active;
        $schedule = $f ? $f->schedule() : collect();
        $numbers = $schedule->keyBy(fn ($o) => $o['due']->toDateString());

        $rows = collect($debts->all())->map(function (Debt $d) use ($numbers) {
            $due = $d->fixed_due ?? $d->due_date;
            $occ = $d->fixed_due ? $numbers->get($d->fixed_due->toDateString()) : null;
            $left = $d->remaining();

            return [
                'debt' => $d, 'due' => $due, 'n' => $occ['n'] ?? null, 'of' => $occ['of'] ?? null,
                'amount' => (float) $d->amount, 'left' => $left,
                'state' => match (true) {
                    $left <= 0.004 => 'paid',
                    (bool) $due?->lt(today()) => 'overdue',
                    $d->paid() > 0 => 'partial',
                    ! self::isNow($d) => 'later',
                    default => 'pending',
                },
            ];
        });

        // Cuotas futuras del calendario que todavía no se han generado
        if ($live) {
            $have = $rows->map(fn ($r) => $r['debt']->fixed_due?->toDateString())->filter()->flip();
            foreach ($schedule as $o) {
                if ($o['due']->gte(today()) && ! $have->has($o['due']->toDateString())) {
                    $amount = round($f->cuotaAmount($o['n'], $o['of']) * (float) $first->percent / 100, 2);
                    $rows->push(['debt' => null, 'due' => $o['due'], 'n' => $o['n'], 'of' => $o['of'], 'amount' => $amount, 'left' => $amount, 'state' => 'later']);
                }
            }
        }

        $rows = $rows->sortBy(fn ($r) => $r['due']?->toDateString() ?? '9999')->values();

        $title = $f?->name
            ?? ($first->kind === 'owe' && ! $first->transaction ? $first->getAttribute('person') : null)
            ?? ($first->transaction?->note ?: ($first->transaction?->category?->fullName() ?? preg_replace('/^Gasto compartido: /', '', (string) $first->note)));

        return [
            'debt' => $first, 'fixed' => $f, 'title' => $title ?: 'Gasto compartido', 'rows' => $rows,
            // La siguiente por pagar: primero una ya generada; si no hay, la próxima programada
            'next' => $rows->first(fn ($r) => $r['debt'] && $r['left'] > 0.004) ?? $rows->first(fn ($r) => $r['state'] !== 'paid'),
            'ends' => $schedule->last()['due'] ?? null, 'count' => $schedule->count(),
        ];
    }
}
