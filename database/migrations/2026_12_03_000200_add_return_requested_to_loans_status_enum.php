<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            ALTER TABLE loans
            MODIFY status ENUM(
                'pending',
                'approved',
                'rejected',
                'handed_over',
                'return_requested',
                'returned',
                'cancelled'
            ) NOT NULL DEFAULT 'pending'
        ");
    }

    public function down(): void
    {
        // Pengajuan pengembalian dikembalikan ke status dipinjam sebelum nilai enum dihapus
        DB::table('loans')
            ->where('status', 'return_requested')
            ->update(['status' => 'handed_over']);

        DB::statement("
            ALTER TABLE loans
            MODIFY status ENUM(
                'pending',
                'approved',
                'rejected',
                'handed_over',
                'returned',
                'cancelled'
            ) NOT NULL DEFAULT 'pending'
        ");
    }
};
