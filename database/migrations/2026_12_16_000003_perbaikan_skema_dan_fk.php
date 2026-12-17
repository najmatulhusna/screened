<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan skema + FK untuk database lama (produksi).
 *
 * Dua masalah digabung dalam satu migration:
 *
 * 1. KOLOM/TABEL HILANG — sebagian ditambahkan dengan cara MENGEDIT migration
 *    lama, sehingga database yang sudah menjalankan migration itu lebih dulu
 *    tidak pernah mendapatkannya -> error "Unknown column ... in 'field list'"
 *    (mis. halaman admin transaksi, laporan pembayaran). Tabel payment_approvals
 *    / payment_locks juga dibuat manual di produksi.
 *
 * 2. FK TANPA CASCADE — `payment_approvals.transaction_id` dan
 *    `payment_locks.transaction_id` di produksi tidak punya ON DELETE CASCADE
 *    -> menghapus transaksi error 500:
 *      1451 Cannot delete or update a parent row: a foreign key constraint fails
 *
 * Migration ini idempoten: hanya menambah kolom/tabel yang belum ada dan hanya
 * menimpa constraint yang delete_rule-nya bukan CASCADE. Aman dijalankan
 * berulang di instalasi mana pun.
 */
return new class extends Migration
{
    /** @var list<string> tabel anak transaksi yang FK-nya dipaksa CASCADE */
    private const CASCADE_TABLES = ['payment_approvals', 'payment_locks'];

    public function up(): void
    {
        $this->repairSchema();
        $this->repairForeignKeys();
    }

    /**
     * Perbaikan bersifat tambahan (additive) - tidak dibatalkan.
     */
    public function down(): void
    {
        //
    }

    /* ================= bagian 1: kolom/tabel yang hilang ================= */

    private function repairSchema(): void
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

    private function addColumnIfMissing(string $table, string $column, \Closure $definition): void
    {
        if (! Schema::hasTable($table) || Schema::hasColumn($table, $column)) {
            return;
        }

        Schema::table($table, $definition);
    }

    /* ============ bagian 2: FK anak transaksi -> ON DELETE CASCADE ============ */

    private function repairForeignKeys(): void
    {
        // information_schema hanya ada di MySQL (SQLite/CI tidak perlu)
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        foreach (self::CASCADE_TABLES as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $name = $this->constraintName($table);

            if ($name === null) {
                continue; // kolomnya tidak menunjuk transactions — jangan disentuh
            }

            if (strtoupper((string) $this->deleteRule($table, $name)) === 'CASCADE') {
                continue; // sudah cascade, tidak perlu diubah
            }

            DB::statement("ALTER TABLE `{$table}` DROP FOREIGN KEY `{$name}`");
            DB::statement(
                "ALTER TABLE `{$table}` ADD CONSTRAINT `{$name}` "
                .'FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) '
                .'ON DELETE CASCADE ON UPDATE CASCADE'
            );
        }
    }

    /** Nama constraint FK transaction_id -> transactions (null bila tidak ada). */
    private function constraintName(string $table): ?string
    {
        $rows = DB::select(
            "SELECT CONSTRAINT_NAME
               FROM information_schema.KEY_COLUMN_USAGE
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND COLUMN_NAME = 'transaction_id'
                AND REFERENCED_TABLE_NAME = 'transactions'",
            [$table]
        );

        return $rows[0]->CONSTRAINT_NAME ?? null;
    }

    private function deleteRule(string $table, string $constraint): ?string
    {
        $rows = DB::select(
            'SELECT DELETE_RULE
               FROM information_schema.REFERENTIAL_CONSTRAINTS
              WHERE CONSTRAINT_SCHEMA = DATABASE()
                AND TABLE_NAME = ?
                AND CONSTRAINT_NAME = ?',
            [$table, $constraint]
        );

        return $rows[0]->DELETE_RULE ?? null;
    }
};
