<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Perbaikan skema lama (kolom yang ditambahkan lewat edit migration) +
 * AUTO_MIGRATE untuk host yang tidak punya langkah artisan saat deploy.
 */
class SchemaRepairTest extends TestCase
{
    use RefreshDatabase;

    public function test_repair_migration_restores_missing_telegram_columns(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['telegram_chat_id', 'telegram_verified_at']);
        });

        $this->assertFalse(Schema::hasColumn('users', 'telegram_chat_id'));

        $migration = include database_path('migrations/2026_12_16_000003_perbaikan_skema_dan_fk.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'telegram_chat_id'));
        $this->assertTrue(Schema::hasColumn('users', 'telegram_verified_at'));
        $this->assertTrue(Schema::hasColumn('users', 'vip_until'));
    }

    public function test_auto_migrate_runs_pending_migration_on_request(): void
    {
        // pura-pura database ketinggalan satu migration
        Schema::drop('user_watchlists');
        DB::table('migrations')->where('migration', '2026_11_05_000001_watchlists')->delete();
        $this->assertFalse(Schema::hasTable('user_watchlists'));

        config(['app.auto_migrate' => true]);

        $provider = new AppServiceProvider($this->app);
        $method = new ReflectionMethod($provider, 'runPendingMigrations');
        $method->setAccessible(true);
        $method->invoke($provider);

        $this->assertTrue(
            Schema::hasTable('user_watchlists'),
            'Migration yang belum jalan harus dijalankan otomatis'
        );
        $this->assertDatabaseHas('migrations', ['migration' => '2026_11_05_000001_watchlists']);
    }

    /**
     * Bagian FK migration gabungan (1451 "Cannot delete or update a parent row")
     * harus aman dijalankan di driver non-MySQL (no-op) dan idempoten.
     */
    public function test_fk_cascade_repair_migration_runs_safely(): void
    {
        $migration = include database_path('migrations/2026_12_16_000003_perbaikan_skema_dan_fk.php');

        $migration->up();   // SQLite -> early return (but no exception)
        $migration->up();   // idempoten: boleh dipanggil berulang

        $this->assertTrue(Schema::hasTable('payment_approvals'));
        $this->assertTrue(Schema::hasTable('transaction_log'));
    }
}
