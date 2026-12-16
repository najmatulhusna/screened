<?php

namespace App\Providers;

use App\Models\Review;
use App\Observers\ReviewObserver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Review::observe(ReviewObserver::class);

        // Paksa session berbasis cookie di luar local. Filesystem & database di
        // Wasmer Edge tidak persist antar request sehingga session berbasis
        // file/database gagal memvalidasi token CSRF -> 419 Page Expired.
        if (!app()->isLocal()) {
            config(['session.driver' => 'cookie']);
        }

        $this->runPendingMigrations();
    }

    /**
     * Jalankan migration yang belum jalan (dinyalakan lewat AUTO_MIGRATE).
     *
     * Host tempat aplikasi ini dideploy (Wasmer) tidak punya langkah artisan
     * saat deploy, jadi tanpa ini database produksi selalu ketinggalan skema
     * -> error "Unknown column" di halaman admin & laporan pembayaran.
     *
     * Gagal migration TIDAK mematikan aplikasi: hanya dicatat ke log, dan
     * dicoba lagi pada request berikutnya / restart server berikutnya.
     */
    private function runPendingMigrations(): void
    {
        // Di CLI (artisan) jangan dijalankan supaya perintah migrate manual
        // tetap berjalan sesuai perintah user; di unit test tetap jalan agar
        // bisa diuji.
        if (! config('app.auto_migrate')
            || (app()->runningInConsole() && ! app()->runningUnitTests())) {
            return;
        }

        try {
            $hasUsers = Schema::hasTable('users');
            $hasHistory = Schema::hasTable('migrations');

            // Database lama yang tabelnya dibuat manual (tanpa riwayat migrasi):
            // menjalankan migrate pasti gagal "table already exists" -> minta
            // dibereskan manual supaya tidak mencoba terus setiap request.
            if ($hasUsers && (! $hasHistory || DB::table('migrations')->count() === 0)) {
                Log::error('AUTO_MIGRATE: tabel sudah ada tetapi riwayat migrasi kosong. '
                    .'Jalankan "php artisan migrate --force" sekali secara manual.');

                return;
            }

            Artisan::call('migrate', ['--force' => true]);
        } catch (\Throwable $e) {
            Log::error('AUTO_MIGRATE gagal: '.$e->getMessage());
        }
    }
}
