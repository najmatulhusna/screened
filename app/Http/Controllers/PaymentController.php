<?php

namespace App\Http\Controllers;

use App\Models\Transaction;
use App\Models\User;
use App\Models\VipPackage;
use App\Services\MidtransService;
use App\Services\PaymentLockService;
use App\Services\PaymentNotifier;
use App\Services\PaymentReviewService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class PaymentController extends Controller
{
    /**
     * Halaman VIP (terbuka untuk tamu & user login).
     * - Tamu / non-VIP : lihat harga + tombol beli (login dulu bila belum login)
     * - User VIP       : masa berlaku + kartu harga untuk perpanjang
     * - User login     : melihat status pembayaran terakhirnya
     */
    public function vipPage()
    {
        $user = auth()->user();

        $price = (float) SettingsService::get('vip_price', 30000);
        $days = (int) SettingsService::get('vip_days', 30);

        // kartu yang ditampilkan: paket dari admin; kalau belum ada, pakai harga pengaturan
        $packages = VipPackage::active()->orderBy('price')->orderBy('duration_days')->get();

        if ($packages->isEmpty()) {
            $packages = collect([
                new VipPackage([
                    'name' => 'VIP SCREENED',
                    'price' => (int) $price,
                    'duration_days' => $days,
                ]),
            ]);
        }

        // status pembayaran terakhir user (ditampilkan sebagai panel di halaman VIP)
        $payState = null;

        if ($user) {
            $last = Transaction::where('users_id', $user->id)
                ->where('type', 'vip')
                ->with('latestApproval')
                ->latest()
                ->first();

            if ($last && $last->created_at->gte(now()->subDays(3))) {
                // pending lama tanpa pemeriksaan admin = order yang ditinggalkan, jangan ditampilkan
                $abandoned = $last->status === Transaction::STATUS_PENDING
                    && ! $last->latestApproval
                    && $last->created_at->lt(now()->subDay());

                if (! $abandoned) {
                    $payState = $last->userStatus() + [
                        'order_id' => $last->midtrans_order_id,
                        'amount' => (float) $last->amount,
                    ];
                }
            }
        }

        return view('vip', [
            'price' => $price,
            'days' => $days,
            'isVip' => (bool) ($user && $user->isVip()),
            'vipUntil' => $user?->vip_until,
            'vipCountdown' => $user?->vipCountdownText(),
            'packages' => $packages,
            'payState' => $payState,
        ]);
    }

    /** Checkout sesi Snap untuk VIP. */
    public function checkout(Request $request)
    {
        if (! auth()->check()) {
            return response()->json(['message' => 'Silakan login terlebih dahulu.'], 401);
        }

        $user = auth()->user();

        // user VIP tetap boleh bayar -> masa aktifnya menumpuk (perpanjangan)
        // harga & durasi diambil dari paket VIP pilihan (atau pengaturan admin bila tanpa paket)
        $package = null;
        if ($request->filled('package_id')) {
            $package = VipPackage::active()->find($request->input('package_id'));

            if (! $package) {
                return response()->json(['message' => 'Paket VIP tidak ditemukan atau sudah nonaktif.'], 422);
            }
        }

        $price = $package ? (float) $package->price : (float) SettingsService::get('vip_price', 30000);
        $days = $package ? (int) $package->duration_days : (int) SettingsService::get('vip_days', 30);
        $planName = $package ? $package->name : 'VIP SCREENED';

        if ($price <= 0) {
            return response()->json(['message' => 'Harga VIP belum dikonfigurasi admin.'], 422);
        }

        // pakai ulang transaksi pending yang masih baru supaya order_id tidak menumpuk
        $existing = Transaction::where('users_id', $user->id)
            ->where('type', 'vip')
            ->where('status', Transaction::STATUS_PENDING)
            ->where('created_at', '>=', now()->subHours(24))
            ->latest()
            ->first();

        // order yang sedang diperiksa admin tidak boleh dibayar ulang / diubah
        if ($existing && $existing->hasPendingReview()) {
            return response()->json([
                'message' => 'Pembayaran sebelumnya sedang diperiksa admin. Mohon tunggu hasilnya.',
            ], 409);
        }

        $orderId = $existing?->midtrans_order_id
            ?? 'VIP-'.$user->id.'-'.now()->format('YmdHis').'-'.Str::upper(Str::random(4));

        $returnUrl = $request->input('return_url');
        if (is_string($returnUrl) && $returnUrl !== '') {
            session(['payment_return_url' => $returnUrl]);
        }

        try {
            $snap = app(MidtransService::class)->createSnapTransaction(
                $orderId,
                $price,
                [
                    [
                        'id' => 'vip-'.$days,
                        'price' => (int) $price,
                        'quantity' => 1,
                        'name' => $planName.' '.$days.' hari',
                    ],
                ],
                [
                    'first_name' => $user->name ?: $user->username,
                    'email' => $user->email,
                ]
            );
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage()], 500);
        }

        $transaction = Transaction::updateOrCreate(
            ['midtrans_order_id' => $orderId],
            [
                'users_id' => $user->id,
                'type' => 'vip',
                'amount' => $price,
                'duration_days' => $days,
                'status' => Transaction::STATUS_PENDING,
                'snap_token' => $snap['token'],
                'expires_at' => now()->addMinutes(30),
            ]
        );

        // hanya transaksi BARU yang dikabarkan (order pending lama tidak notifikasi ulang)
        if ($transaction->wasRecentlyCreated) {
            PaymentNotifier::created($transaction->load('user'));
        }

        return response()->json([
            'token' => $snap['token'],
            'redirect_url' => $snap['redirect_url'],
            'order_id' => $orderId,
        ]);
    }

    /**
     * Status transaksi untuk polling dari browser.
     * Localhost tidak menerima callback Midtrans, jadi kalau masih pending
     * kita cek langsung ke API Midtrans v2.
     */
    public function status(Request $request, $orderId)
    {
        if (! auth()->check()) {
            return response()->json(['message' => 'Silakan login.'], 401);
        }

        $transaction = Transaction::where('midtrans_order_id', $orderId)
            ->where('users_id', auth()->id())
            ->firstOrFail();

        if ($transaction->status !== Transaction::STATUS_SUCCESS) {
            try {
                $remote = app(MidtransService::class)->getStatus($orderId);
            } catch (\Throwable $e) {
                // key belum terisi / Midtrans tidak terjangkau: pakai status di DB saja
                $remote = null;
            }

            if ($remote) {
                $this->applyMidtransStatus($transaction, $remote, 'poll');
                $transaction->refresh();
            }
        }

        $transaction->load('latestApproval');

        return response()->json([
            'status' => $transaction->status,
            'review' => (bool) $transaction->latestApproval?->isPending(),
            'rejected' => (bool) $transaction->latestApproval?->isRejected(),
            'label' => $transaction->userStatus()['label'],
            'vip_until' => optional(auth()->user()->fresh())->vip_until?->toDateTimeString(),
        ]);
    }

    /**
     * User melapor "sudah bayar tapi VIP tidak aktif".
     * Transaksi dimasukkan ke antrean verifikasi + notifikasi Telegram admin
     * (topik laporan — placeholder TELEGRAM_THREAD_ISSUE).
     */
    public function report(Request $request)
    {
        $data = $request->validate([
            'order_id' => 'required|string|max:100',
            'message' => 'nullable|string|max:500',
        ]);

        $transaction = Transaction::where('midtrans_order_id', $data['order_id'])
            ->where('users_id', auth()->id())
            ->first();

        if (! $transaction) {
            return back()->with('error', 'Order tidak ditemukan atau bukan milikmu.');
        }

        // cegah spam laporan (Telegram & bell admin)
        $key = 'payment-report:'.auth()->id().':'.$transaction->id;

        if (RateLimiter::tooManyAttempts($key, 3)) {
            return back()->with('error', 'Terlalu banyak laporan. Tunggu '.RateLimiter::availableIn($key).' detik lagi.');
        }

        RateLimiter::hit($key, 600);

        $message = trim($data['message'] ?? '');

        if ($message === '') {
            $message = 'User melapor sudah bayar tapi VIP belum aktif.';
        }

        [$ok, $text] = app(PaymentReviewService::class)->reportIssue($transaction, $message);

        return back()->with($ok ? 'success' : 'info', $text);
    }

    /** Callback notifikasi Midtrans (server-to-server, signature diverifikasi). */
    public function callback(Request $request)
    {
        $payload = $request->all();

        if (! app(MidtransService::class)->verifyNotification($payload)) {
            return response()->json(['message' => 'Invalid signature'], 403);
        }

        $transaction = Transaction::where('midtrans_order_id', $payload['order_id'] ?? '')->first();

        if (! $transaction) {
            return response()->json(['message' => 'Order not found'], 404);
        }

        // pastikan jumlah bayar sesuai yang kita tagih
        if (isset($payload['gross_amount'])
            && (float) $payload['gross_amount'] !== (float) $transaction->amount) {
            // nominal tidak cocok -> jangan diproses otomatis, minta pemeriksaan admin
            app(PaymentReviewService::class)->flag(
                $transaction,
                'Nominal notifikasi (Rp '.number_format((float) $payload['gross_amount'], 0, ',', '.')
                .') tidak sama dengan tagihan (Rp '.number_format((float) $transaction->amount, 0, ',', '.').').',
                'webhook'
            );

            return response()->json(['message' => 'Amount mismatch'], 403);
        }

        $this->applyMidtransStatus($transaction, $payload, 'webhook');

        return response()->json(['message' => 'OK']);
    }

    /**
     * Halaman return setelah pembayaran (Finish URL dari Snap).
     *
     * Query `order_id`/`transaction_status` yang ditempel Midtrans TIDAK dipercaya
     * mentah-mentah (bisa dipalsukan user) -> status diverifikasi ulang ke API
     * Midtrans, sama seperti endpoint polling, sebelum user dikembalikan.
     */
    public function done(Request $request)
    {
        $orderId = $request->query('order_id');

        if (is_string($orderId) && $orderId !== '' && auth()->check()) {
            $transaction = Transaction::where('midtrans_order_id', $orderId)
                ->where('users_id', auth()->id())
                ->first();

            if ($transaction && $transaction->status !== Transaction::STATUS_SUCCESS) {
                try {
                    $remote = app(MidtransService::class)->getStatus($orderId);

                    if ($remote) {
                        $this->applyMidtransStatus($transaction, $remote, 'redirect');
                    }
                } catch (\Throwable $e) {
                    // status bisa menyusul lewat webhook/polling; jangan gagalkan redirect
                    report($e);
                }
            }
        }

        $returnUrl = session()->pull('payment_return_url', '/');

        // hanya izinkan kembali ke halaman sendiri (cegah open redirect)
        if (! is_string($returnUrl)
            || ! (str_starts_with($returnUrl, url('/'))
                || (str_starts_with($returnUrl, '/') && ! str_starts_with($returnUrl, '//')))) {
            $returnUrl = '/';
        }

        return redirect($returnUrl);
    }

    /**
     * Terapkan status dari payload Midtrans ke transaksi + aktifkan VIP bila sukses.
     *
     * Aman dipanggil berkali-kali (webhook duplikat / polling bersamaan):
     *  - dikunci lewat payment_locks (lock yang tertinggal > 120 detik otomatis
     *    dianggap stale) supaya satu transaksi hanya diproses satu proses
     *    pada satu waktu;
     *  - dijalankan dalam database transaction + lockForUpdate pada baris
     *    transaksi, sehingga transisi ke 'success' hanya terjadi SEKALI
     *    (VIP tidak pernah aktif dua kali untuk transaksi yang sama);
     *  - transaksi yang sudah DITOLAK admin tidak diaktifkan otomatis;
     *  - notifikasi dikirim SETELAH commit & lock dilepas.
     */
    private function applyMidtransStatus(Transaction $transaction, array $payload, string $source = 'webhook'): void
    {
        $locks = app(PaymentLockService::class);
        $lock = $locks->acquire($transaction, $source);

        if (! $lock) {
            // sedang diproses proses lain -> biarkan; pemanggil berikutnya
            // (polling browser / retry Midtrans) membaca status terbaru dari DB.
            return;
        }

        $note = 'selesai';

        try {
            $result = DB::transaction(function () use ($transaction, $payload, $source) {
                $fresh = Transaction::whereKey($transaction->id)->lockForUpdate()->first();

                if (! $fresh) {
                    return ['events' => []];
                }

                // SUDAH SUKSES -> jangan pernah memberi VIP lagi (idempoten).
                if ($fresh->status === Transaction::STATUS_SUCCESS) {
                    return ['events' => [], 'status' => Transaction::STATUS_SUCCESS];
                }

                // sudah DITOLAK admin (final) -> jangan aktifkan VIP / ubah status otomatis
                if ($fresh->latestApproval?->isRejected()) {
                    return ['events' => [], 'status' => $fresh->status];
                }

                $midtransStatus = $payload['transaction_status'] ?? null;
                $events = [];

                // status tidak jelas / fraud challenge -> minta pemeriksaan admin
                $reviewReason = $this->reviewReason($midtransStatus, $payload);

                if ($reviewReason !== null) {
                    if (app(PaymentReviewService::class)->recordPending($fresh, $reviewReason, $source)) {
                        $events[] = ['type' => 'review', 'reason' => $reviewReason];
                    }

                    return ['events' => $events, 'status' => $fresh->status];
                }

                $status = app(MidtransService::class)->mapStatus($midtransStatus);

                if ($status === Transaction::STATUS_SUCCESS) {
                    $fresh->status = Transaction::STATUS_SUCCESS;
                    $fresh->paid_at = $fresh->paid_at ?: now();

                    if (! empty($payload['payment_type'])) {
                        $fresh->payment_method = $payload['payment_type'];
                    }

                    $fresh->save();

                    // tutup antrean verifikasi bila ada: pembayaran sudah terkonfirmasi
                    app(PaymentReviewService::class)->closeOnSuccess($fresh);

                    $user = User::find($fresh->users_id);
                    if ($user) {
                        // pakai durasi dari transaksi; kalau data lama kosong, pakai pengaturan admin
                        $days = $fresh->duration_days ?: (int) SettingsService::get('vip_days', 30);
                        $user->extendVip($days);
                    }

                    $events[] = ['type' => 'succeeded'];

                    return ['events' => $events, 'status' => Transaction::STATUS_SUCCESS];
                }

                // pending / gagal / kedaluwarsa: catat hanya bila statusnya berubah
                if ($status !== $fresh->status) {
                    $fresh->status = $status;

                    if (! empty($payload['payment_type'])) {
                        $fresh->payment_method = $payload['payment_type'];
                    }

                    $fresh->save();

                    if (in_array($status, [Transaction::STATUS_FAILED, Transaction::STATUS_EXPIRED], true)) {
                        $events[] = ['type' => 'failed'];

                        // Pembayaran tidak berhasil -> langsung masuk antrean verifikasi.
                        // Kalau user melapor "sudah bayar tapi VIP tidak aktif", admin tinggal
                        // memeriksa baris ini tanpa harus membuat antrean dari nol.
                        $reason = $status === Transaction::STATUS_EXPIRED
                            ? 'Pembayaran kedaluwarsa. Menunggu laporan user bila ternyata sudah bayar.'
                            : 'Pembayaran gagal. Menunggu laporan user bila ternyata sudah bayar.';

                        if (app(PaymentReviewService::class)->recordPending($fresh, $reason, $source)) {
                            $events[] = ['type' => 'queued', 'reason' => $reason];
                        }
                    }
                }

                // pending yang jelas-jelas lewat batas waktu order tapi Midtrans
                // masih menyebut pending -> status tidak jelas, minta verifikasi admin
                // (grace 5 menit supaya tidak menyalakan alarm karena selisih detik)
                if ($fresh->status === Transaction::STATUS_PENDING
                    && $midtransStatus === 'pending'
                    && $fresh->expires_at
                    && $fresh->expires_at->copy()->addMinutes(5)->isPast()
                    && app(PaymentReviewService::class)->recordPending(
                        $fresh,
                        'Konfirmasi Midtrans belum diterima melewati batas waktu order.',
                        $source
                    )) {
                    $events[] = ['type' => 'review', 'reason' => 'Konfirmasi Midtrans belum diterima melewati batas waktu order.'];
                }

                return ['events' => $events, 'status' => $fresh->status];
            });
        } catch (\Throwable $e) {
            $note = 'gagal: '.Str::limit($e->getMessage(), 80, '');

            throw $e;
        } finally {
            // lock SELALU dilepas, termasuk saat proses gagal
            $locks->release($lock, $note);
        }

        $this->fireEvents($transaction, $result['events'] ?? []);
    }

    /** Alasan transaksi harus diperiksa admin (null = aman diproses otomatis). */
    private function reviewReason(?string $midtransStatus, array $payload): ?string
    {
        $known = ['capture', 'settlement', 'pending', 'deny', 'cancel', 'expire'];

        if ($midtransStatus === null || $midtransStatus === '') {
            return 'Notifikasi Midtrans tidak memiliki transaction_status.';
        }

        if (! in_array($midtransStatus, $known, true)) {
            return "Status Midtrans tidak dikenal: {$midtransStatus}.";
        }

        if (in_array($midtransStatus, ['capture', 'settlement'], true)
            && ($payload['fraud_status'] ?? '') === 'challenge') {
            return 'Pembayaran berstatus challenge (perlu pemeriksaan fraud).';
        }

        return null;
    }

    /**
     * Kirim notifikasi setelah commit & lock dilepas.
     * Kegagalan notifikasi tidak mempengaruhi status transaksi.
     */
    private function fireEvents(Transaction $transaction, array $events): void
    {
        if (! $events) {
            return;
        }

        $fresh = $transaction->fresh(['user']);

        foreach ($events as $event) {
            try {
                match ($event['type'] ?? '') {
                    'succeeded' => PaymentNotifier::succeeded($fresh ?? $transaction),
                    'failed' => PaymentNotifier::failed($fresh ?? $transaction),
                    'review' => PaymentNotifier::needsReview(
                        $fresh ?? $transaction,
                        (string) ($event['reason'] ?? 'Membutuhkan pemeriksaan admin.')
                    ),
                    // pembayaran gagal -> masuk antrean: kabari admin saja
                    // (user sudah dapat notifikasi "pembayaran gagal")
                    'queued' => PaymentNotifier::queuedForReview(
                        $fresh ?? $transaction,
                        (string) ($event['reason'] ?? 'Pembayaran masuk antrean verifikasi.')
                    ),
                    default => null,
                };
            } catch (\Throwable $e) {
                report($e); // notifikasi gagal tidak boleh menggagalkan webhook
            }
        }
    }
}