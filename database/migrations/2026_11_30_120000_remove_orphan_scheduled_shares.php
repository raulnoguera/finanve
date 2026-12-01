<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Limpia cuotas compartidas que quedaron de gastos fijos ya eliminados (sin gasto real y sin pagos). */
    public function up(): void
    {
        DB::table('debts')->whereNull('transaction_id')
            ->whereIn('fixed_expense_id', DB::table('fixed_expenses')->whereNotNull('deleted_at')->select('id'))
            ->whereNotIn('id', DB::table('debt_payments')->select('debt_id'))
            ->delete();
    }

    public function down(): void {}
};
