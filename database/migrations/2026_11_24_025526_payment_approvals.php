<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Tabel sudah ada di database produksi (dibuat manual) -> no-op supaya aman.
        if (Schema::hasTable('payment_approvals')) {
            return;
        }

        Schema::create('payment_approvals', function (Blueprint $table) {
            $table->id();
            $table  ->foreignId('transaction_id')
                    ->constrained('transactions')
                    ->cascadeOnDelete();
            $table  ->foreignId('admin_id')
                    ->nullable()
                    ->constrained('admin')
                    ->nullOnDelete();
            // Kolom "status" (bukan approval_status) — sesuai model & DB yang sudah ada.
            $table->string('status', 20)->default('pending');
            $table->string('source', 30)->default('system');

            $table->text('note')->nullable();
            $table->string('midtrans_order_id', 100)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['transaction_id', 'status']);
            $table->index('status');
            $table->index('midtrans_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_approvals');
    }
};
