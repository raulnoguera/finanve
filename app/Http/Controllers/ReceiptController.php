<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Services\ReceiptStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ReceiptController extends Controller
{
    public function show(Request $r, Transaction $transaction)
    {
        $this->own($r, $transaction);
        abort_unless($transaction->receipt_path && Storage::disk('local')->exists($transaction->receipt_path), 404);

        return Storage::disk('local')->response($transaction->receipt_path, 'factura-'.$transaction->id.'.jpg', [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    /** Adjunta (o reemplaza) la foto de la factura de un gasto ya registrado. */
    public function store(Request $r, Transaction $transaction, ReceiptStorage $receipts)
    {
        $this->own($r, $transaction);
        abort_unless($transaction->type === 'expense', 422);
        $r->validate(['receipt' => ['required', ...ReceiptStorage::RULES]]);

        $old = $transaction->receipt_path;
        $transaction->update(['receipt_path' => $receipts->store($r->file('receipt'), $transaction->household_id)]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        return back()->with('ok', 'Foto de la factura guardada.');
    }

    public function destroy(Request $r, Transaction $transaction)
    {
        $this->own($r, $transaction);
        if ($transaction->receipt_path) {
            Storage::disk('local')->delete($transaction->receipt_path);
            $transaction->update(['receipt_path' => null]);
        }

        return back()->with('ok', 'Foto eliminada.');
    }
}
