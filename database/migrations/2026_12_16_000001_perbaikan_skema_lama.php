<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan skema untuk database yang sudah jalan lama (produksi).
 *
 * Sebagian kolom ditambahkan dengan cara MENGEDIT migration lama, sehingga
 * database yang sudah menjalankan migration itu lebih dulu tidak pernah
 * mendapatkannya -> error "Unknown column ... in 'field list'" (mis. halaman
 * admin transaksi, laporan pembayaran).
 *
 * Migration ini idempoten: hanya menambah bila kolom/tabelnya belum ada,
 * jadi aman dijalankan berulang di instalasi mana pun.
 */
return new class extends Migration
{
    public function up(): void
    {
        // users - ditambahkan lewat edit 0001_01_01_000000_create_users_table
        $this->addColumnIfMissing('users', 'vip_until', fn (Blueprint $t) => $t->timestamp('vip_until')->nullable());
        $this->addColumnIfMissing('users', 'telegram_chat_id', fn (Blueprint $t) => $t->string('telegram_chat_id', 30)->nullable());
        $this->addColumnIfMissing('users', 'telegram_verified_at', fn (Blueprint $t) => $t->timestamp('telegram_verified_at')->nullable());

        // watch_items - kolom yang dulu ditambahkan lewat migration terpisah
        $this->addColumnIfMissing('watch_items', 'episodes', fn (Blueprint $t) => $t->longtext('episodes')->nullable());
        $this->addColumnIfMissing('watch_items', 'free_preview_minutes', fn (Blueprint $t) => $t->unsignedSmallInteger('free_preview_minutes')->default(10));
        $this->addColumnIfMissing('watch_items', 'trailer_url', fn (Blueprint $t) => $t->string('trailer_url')->nullable());

        // reviews
        $this->addColumnIfMissing('reviews', 'review_text', fn (Blueprint $t) => $t->text('review_text')->nullable());

        // notifikasi bell - dulu dibuat manual di database produksi
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Perbaikan bersifat tambahan (additive) - tidak dibatalkan.
     */
    public function down(): void
    {
        //
    }

    private function addColumnIfMissing(string $table, string $column, \Closure $definition): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, $definition);
    }
};
