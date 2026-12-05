<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * EMIs covered on old software receipts (supabase/migrations/20261205000048_old_receipt_emis_covered.sql).
 * Empty = as before (gap to the next receipt's due date, else round(paid / EMI)); a number = what an admin set on one of
 * the last 2 receipts. Only adds an empty column: no row changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // the restore-point copy (rp_legacy_payments) gets the column too, so a restore keeps it
        foreach (['legacy_payments', 'rp_legacy_payments'] as $t) {
            if (! Schema::hasColumn($t, 'installments_covered')) {
                Schema::table($t, fn (Blueprint $b) => $b->unsignedTinyInteger('installments_covered')->nullable());
            }
        }
    }

    /** Kept on purpose: dropping it would lose the EMIs covered admins set. Older code simply ignores the column. */
    public function down(): void {}
};
