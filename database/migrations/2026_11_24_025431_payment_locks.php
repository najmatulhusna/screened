<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tabel ini sudah ada di database produksi (dibuat manual), jadi aman
        // dijalankan berkali-kali pada DB lama.
        if (Schema::hasTable('payment_locks')) {
            return;
        }

        Schema::create('payment_locks', function (Blueprint $table) {
            $table->id();
            $table  ->foreignId('transaction_id')
                    ->constrained('transactions')
                    ->cascadeOnDelete();

            $table->string('lock_type', 30)->default('payment');
            $table->string('locked_by', 100)->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['transaction_id', 'lock_type']);
            $table->index('expires_at');
        });

    }
    
    public function down(): void
    {
        Schema::dropIfExists('payment_locks');
    }
};
