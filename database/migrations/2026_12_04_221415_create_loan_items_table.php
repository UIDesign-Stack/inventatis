<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
   public function up(): void
    {
        Schema::create('loan_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->timestamps();

            $table->unique(['loan_id', 'item_id']);
        });

        // pindahkan data lama (satu barang per peminjaman)
        DB::statement('INSERT INTO loan_items (loan_id, item_id, quantity, created_at, updated_at)
                       SELECT id, item_id, quantity, NOW(), NOW() FROM loans WHERE item_id IS NOT NULL');

        Schema::table('loans', function (Blueprint $table) {
            $table->dropConstrainedForeignId('item_id');
            $table->dropColumn('quantity');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_items');
    }
};
