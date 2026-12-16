<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * FK payment_approvals & payment_locks -> transactions dibuat ON DELETE CASCADE.
 *
 * Tabel itu dibuat MANUAL di database produksi (migration lamanya no-op saat
 * tabel sudah ada), jadi foreign key-nya tidak punya ON DELETE CASCADE ->
 * menghapus transaksi error 500:
 *   SQLSTATE[23000]: 1451 Cannot delete or update a parent row:
 *   FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`)
 *
 * Idempoten: hanya menimpa constraint yang delete_rule-nya bukan CASCADE,
 * dan hanya di MySQL (information_schema). Aman dijalankan berulang.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['payment_approvals', 'payment_locks'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return; // information_schema hanya ada di MySQL (SQLite tidak perlu)
        }

        foreach (self::TABLES as $table) {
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

    /**
     * Perbaikan bersifat tambahan (additive) - tidak dibatalkan.
     */
    public function down(): void
    {
        //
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
