<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ganti tabel `payment_locks` dengan `transaction_log`.
 *
 * payment_locks dulu dipakai sebagai KUNCI proses pembayaran; kunci itu sudah
 * tidak diperlukan lagi karena webhook/approve tetap aman lewat
 * lockForUpdate + cek idempoten (status 'success' tidak pernah diproses
 * dua kali). Sebagai gantinya tersedia JEJAK AUDIT perubahan data transaksi
 * yang diisi otomatis oleh TRIGGER SQL pada tabel `transactions`:
 *
 *  - AFTER INSERT -> 1 baris log: action='insert', new_data berisi isi baris
 *  - AFTER UPDATE -> 1 baris log: action='update', old_data & new_data
 *                    berisi snapshot baris SEBELUM & SESUDAH perubahan
 *  - AFTER DELETE -> 1 baris log: action='delete', old_data berisi baris
 *                    yang dihapus (log sengaja TANPA FK ke transactions
 *                    supaya jejak penghapusan tidak ikut terhapus)
 *
 * Snapshot disimpan sebagai JSON (satu baris per aksi, paling mudah dipindai).
 * Trigger dibuat driver-aware: MySQL/MariaDB memakai JSON_OBJECT(), SQLite
 * memakai json_object() (tes unit jalan di SQLite in-memory).
 *
 * BACKFILL: transaksi yang sudah ada sebelum trigger dibuat tidak punya jejak
 * sama sekali -> di migration ini juga diisi 1 baris action='insert' berisi
 * isi transaksi saat ini, sehingga transaction_log berisi data yang sama
 * dengan transactions (hanya transaksi yang belum punya log yang disentuh,
 * riwayat yang sudah terekam tidak ditimpa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transaction_log', function (Blueprint $table) {
            $table->id();
            // tanpa FK: baris log harus tetap ada walau transaksinya dihapus
            $table->unsignedBigInteger('transaction_id');
            $table->string('action', 10);   // insert | update | delete
            $table->json('old_data')->nullable();
            $table->json('new_data')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('transaction_id');
            $table->index('created_at');
        });

        $this->createTriggers();

        // isi log untuk transaksi yang sudah ada sebelum trigger aktif
        $this->backfillExistingTransactions();

        // payment_locks sudah digantikan transaction_log
        Schema::dropIfExists('payment_locks');
    }

    public function down(): void
    {
        $this->dropTriggers();

        Schema::dropIfExists('transaction_log');
    }

    /* ======================= trigger ======================= */

    /** Buat trigger insert/update/delete (drop dulu supaya idempoten). */
    private function createTriggers(): void
    {
        $driver = DB::getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $this->runMysqlTriggers();

            return;
        }

        if ($driver === 'sqlite') {
            $this->runSqliteTriggers();
        }

        // driver lain (pgsql, dll) tidak didukung -> tanpa trigger
    }

    private function dropTriggers(): void
    {
        foreach (['transactions_log_insert', 'transactions_log_update', 'transactions_log_delete'] as $name) {
            try {
                DB::statement("DROP TRIGGER IF EXISTS `{$name}`");
            } catch (\Throwable) {
                // driver tanpa trigger (mis.pgsql) -> abaikan
            }
        }
    }

    /** Kolom transactions yang ikut di-snapshot (hanya yang benar-benar ada). */
    private function columns(): array
    {
        $columns = Schema::getColumnListing('transactions');

        return array_values(array_filter($columns, fn ($c) => $c !== ''));
    }

    /* ======================= backfill ======================= */

    /**
     * Isi yang sama persis dengan trigger:
     *  - action = 'insert'
     *  - old_data = NULL
     *  - new_data = isi baris transaksi saat ini (JSON)
     *  - created_at = waktu transaksi dibuat
     *
     * Hanya transaksi yang belum punya log sama sekali yang disentuh, jadi
     * riwayat yang sudah terekam trigger tidak pernah ditimpa.
     */
    private function backfillExistingTransactions(): void
    {
        $wanted = array_flip($this->columns());

        // kumpulkan id lebih dulu supaya aman terhadap perubahan selama chunking
        $ids = DB::table('transactions')
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')
                    ->from('transaction_log')
                    ->whereColumn('transaction_log.transaction_id', 'transactions.id');
            })
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids->chunk(200) as $chunk) {
            $rows = DB::table('transactions')->whereIn('id', $chunk->all())->get();
            $insert = [];

            foreach ($rows as $row) {
                $insert[] = [
                    'transaction_id' => $row->id,
                    'action' => 'insert',
                    'old_data' => null,
                    'new_data' => $this->snapshotJson(array_intersect_key((array) $row, $wanted)),
                    'created_at' => $row->created_at ?? now(),
                ];
            }

            if ($insert !== []) {
                DB::table('transaction_log')->insert($insert);
            }
        }
    }

    /** Encode snapshot agar tipenya mendekati JSON_OBJECT() milik trigger. */
    private function snapshotJson(array $data): string
    {
        foreach (['id', 'users_id', 'duration_days'] as $column) {
            if (array_key_exists($column, $data) && $data[$column] !== null) {
                $data[$column] = (int) $data[$column];
            }
        }

        if (array_key_exists('amount', $data) && $data['amount'] !== null) {
            $data['amount'] = (float) $data['amount'];
        }

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** MySQL/MariaDB: trigger satu-statement (tanpa BEGIN...END). */
    private function runMysqlTriggers(): void
    {
        $columns = $this->columns();

        $object = function (string $alias) use ($columns): string {
            $parts = [];

            foreach ($columns as $column) {
                $parts[] = "'{$column}', {$alias}.`{$column}`";
            }

            return 'JSON_OBJECT('.implode(', ', $parts).')';
        };

        $insertLog = 'INSERT INTO `transaction_log` '
            . '(`transaction_id`, `action`, `old_data`, `new_data`, `created_at`) '
            . 'VALUES (NEW.`id`, \'insert\', NULL, '.$object('NEW').', NOW())';

        $updateLog = 'INSERT INTO `transaction_log` '
            . '(`transaction_id`, `action`, `old_data`, `new_data`, `created_at`) '
            . 'VALUES (NEW.`id`, \'update\', '.$object('OLD').', '.$object('NEW').', NOW())';

        $deleteLog = 'INSERT INTO `transaction_log` '
            . '(`transaction_id`, ' . '`action`, `old_data`, `new_data`, `created_at`) '
            . 'VALUES (OLD.`id`, \'delete\', '.$object('OLD').', NULL, NOW())';

        DB::statement('DROP TRIGGER IF EXISTS `transactions_log_insert`');
        DB::statement(
            'CREATE TRIGGER `transactions_log_insert` AFTER INSERT ON `transactions` '
            .'FOR EACH ROW '.$insertLog
        );

        DB::statement('DROP TRIGGER IF EXISTS `transactions_log_update`');
        DB::statement(
            'CREATE TRIGGER `transactions_log_update` AFTER UPDATE ON `transactions` '
            .'FOR EACH ROW '.$updateLog
        );

        DB::statement('DROP TRIGGER IF EXISTS `transactions_log_delete`');
        DB::statement(
            'CREATE TRIGGER `transactions_log_delete` AFTER DELETE ON `transactions` '
            .'FOR EACH ROW '.$deleteLog
        );
    }

    /** SQLite: trigger butuh blok BEGIN ... END. */
    private function runSqliteTriggers(): void
    {
        $columns = $this->columns();

        $object = function (string $alias) use ($columns): string {
            $parts = [];

            foreach ($columns as $column) {
                $parts[] = "'{$column}', {$alias}.`{$column}`";
            }

            return 'json_object('.implode(', ', $parts).')';
        };

        $table = 'transaction_log (transaction_id, action, old_data, new_data, created_at)';

        DB::statement('DROP TRIGGER IF EXISTS `transactions_log_insert`');
        DB::statement(
            'CREATE TRIGGER `transactions_log_insert` AFTER INSERT ON `transactions` BEGIN '
            ."INSERT INTO {$table} VALUES (NEW.`id`, 'insert', NULL, {$object('NEW')}, datetime('now'));"
            .' END'
        );

        DB::statement('DROP TRIGGER IF EXISTS `transactions_log_update`');
        DB::statement(
            'CREATE TRIGGER `transactions_log_update` AFTER UPDATE ON `transactions` BEGIN '
            ."INSERT INTO {$table} VALUES (NEW.`id`, 'update', {$object('OLD')}, {$object('NEW')}, datetime('now'));"
            .' END'
        );

        DB::statement('DROP TRIGGER IF EXISTS `transactions_log_delete`');
        DB::statement(
            'CREATE TRIGGER `transactions_log_delete` AFTER DELETE ON `transactions` BEGIN '
            ."INSERT INTO {$table} VALUES (OLD.`id`, 'delete', {$object('OLD')}, NULL, datetime('now'));"
            .' END'
        );
    }
};
