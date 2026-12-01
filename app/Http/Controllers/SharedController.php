<?php

namespace App\Http\Controllers;

use App\Models\Debt;
use App\Models\DebtPayment;
use App\Services\Notifier;
use App\Support\Money;
use App\Support\ShareBoard;
use Illuminate\Http\Request;

class SharedController extends Controller
{
    /** Gastos que otras familias comparten con la cuenta del usuario. Nada más de esas familias es visible. */
    private function mine(Request $r)
    {
        $personIds = $r->user()->linkedPeople()->pluck('id');

        // lent/shared: lo que debo pagar | owe: lo que me deben a mí (yo soy el acreedor)
        return Debt::whereIn('person_id', $personIds)->whereIn('kind', ['lent', 'shared', 'owe']);
    }

    public function index(Request $r)
    {
        $debts = $this->mine($r)->with(['payments.reporter', 'transaction.category.parent', 'user', 'linkedPerson.household', 'fixedExpense'])->get();

        $toPay = $debts->where('kind', '!=', 'owe')->values();
        $toCollect = $debts->where('kind', 'owe')->values();

        // Lo vencido y lo de los próximos días, por moneda (cada familia lleva la suya)
        $now = fn ($list) => $list->groupBy(fn ($d) => $d->linkedPerson->household->currency())
            ->map(fn ($g, $cur) => [ShareBoard::dueNow($g), $cur])
            ->filter(fn ($x) => $x[0] > 0.004)
            ->map(fn ($x) => Money::format($x[0], $x[1]))->values();

        // Historial: cada pago una sola vez, del más reciente al más antiguo
        $timeline = $debts->flatMap(fn ($d) => $d->payments->map(fn ($p) => ['debt' => $d, 'pay' => $p]))
            ->sortByDesc(fn ($x) => $x['pay']->date->toDateString().'|'.str_pad((string) $x['pay']->id, 10, '0', STR_PAD_LEFT))->values()->take(40);

        return view('shared.index', [
            'debts' => $debts, 'timeline' => $timeline, 'pending' => $now($toPay), 'collect' => $now($toCollect),
            'payGroups' => ShareBoard::groups($toPay), 'collectGroups' => ShareBoard::groups($toCollect),
        ]);
    }

    public function pay(Request $r, int $debt, Notifier $notifier)
    {
        $d = $this->mine($r)->with('linkedPerson.household', 'user')->findOrFail($debt);

        $data = $r->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999999'],
            'note' => ['nullable', 'string', 'max:140'],
        ]);

        $left = $d->remaining();
        if ($left <= 0.004) {
            return back()->with('ok', 'Esta parte ya está saldada.');
        }

        $amount = min((float) $data['amount'], $left);
        $payment = $d->payments()->create([
            'amount' => $amount, 'date' => today(), 'reported_by' => $r->user()->id,
            'note' => $data['note'] ?? ($d->kind === 'owe' ? 'Cobro confirmado' : null),
        ]);

        if ($d->fresh('payments')->remaining() <= 0.004) {
            $d->update(['settled_at' => now()]);
        }

        // Aviso a quien registró el gasto
        $owner = $d->user;
        if ($owner && $owner->notify_email) {
            $cur = $d->linkedPerson->household->currency();
            $notifier->safely(fn () => $owner->notify(new \App\Notifications\SharedPaymentReportedNotification($payment, $cur)));
        }

        $rest = $d->fresh('payments')->remaining();
        $who = $d->user?->name ?? 'quien compartió el gasto';

        return back()->with('ok', 'Anotado: '.Money::format($amount, $d->linkedPerson->household->currency()).'. '
            .($rest <= 0.004 ? 'Quedó pagado. ' : 'Falta '.Money::format($rest, $d->linkedPerson->household->currency()).'. ')
            ."Ya le avisamos a {$who}; no hace falta anotarlo otra vez.");
    }
}
