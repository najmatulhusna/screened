<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AdminPaymentNotification;
use App\Notifications\VipPaymentNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Pengirim notifikasi pembayaran VIP.
 *
 * Tiga saluran sekaligus, kegagalannya TIDAK pernah membatalkan transaksi:
 *  1. Bell website admin  -> AdminPaymentNotification (database)
 *  2. Bell website user   -> VipPaymentNotification  (database)
 *  3. Telegram grup admin -> PaymentNotifier::telegram() (thread_payment)
 *  4. Telegram pribadi user -> hanya bila chat id sudah diverifikasi admin
 */
class PaymentNotifier
{
    /* ================== peristiwa pembayaran ================== */

    /** Checkout baru dibuat (belum dibayar). */
    public static function created(Transaction $tx): void
    {
        self::admin($tx, 'Pembayaran VIP baru', 'Menunggu pembayaran', 'Pembayaran VIP baru dibuat.');
        self::userWeb($tx, 'Pembayaran pending', 'Selesaikan pembayaran '.$tx->midtrans_order_id.' agar VIP aktif.', 'warning');
        self::userTg($tx, self::greeting($tx, '⏳', 'Pembayaran VIP kamu berstatus pending.',
            'Order ID: '.self::e($tx->midtrans_order_id)."\nPaket: ".self::pkg($tx)));
    }

    /** Pembayaran terverifikasi otomatis (webhook/polling Midtrans). */
    public static function succeeded(Transaction $tx): void
    {
        self::admin($tx, 'Pembayaran VIP berhasil', 'Berhasil (otomatis)', 'Pembayaran terverifikasi Midtrans.', 'success');
        self::userWeb($tx, 'Pembayaran berhasil', self::activeWebBody($tx), 'success');
        self::userTg($tx, self::activeText($tx, 'PEMBAYARAN VIP BERHASIL'));
    }

    /** Pembayaran gagal / kedaluwarsa — user disuruh coba lagi. */
    public static function failed(Transaction $tx): void
    {
        self::userWeb($tx, 'Pembayaran gagal/kedaluwarsa', 'Order '.$tx->midtrans_order_id.' tidak berhasil. Silakan coba lagi.', 'danger');
    }

    /** Masuk antrean verifikasi admin (nominal aneh, challenge, laporan user, dst). */
    public static function needsReview(Transaction $tx, string $reason): void
    {
        self::admin($tx, 'Pembayaran perlu diperiksa', 'Perlu diperiksa manual', $reason, 'warning');
        self::userWeb($tx, 'Pembayaran sedang diperiksa admin', 'Kami sedang memeriksa pembayaranmu.', 'warning');
        self::userTg($tx, self::greeting($tx, '🔎', 'Pembayaran VIP kamu sedang diperiksa admin.',
            'Order ID: '.self::e($tx->midtrans_order_id)."\nKeterangan: ".self::e($reason)));
    }

    /**
     * Pembayaran gagal/kedaluwarsa masuk antrean verifikasi.
     * Hanya ADMIN yang dikabari — user sudah menerima notifikasi "pembayaran gagal".
     */
    public static function queuedForReview(Transaction $tx, string $reason): void
    {
        self::admin($tx, 'Pembayaran perlu diperiksa', 'Antrean verifikasi (bayar gagal)', $reason, 'warning');
    }

    /** Admin menyetujui -> VIP aktif. */
    public static function approved(Transaction $tx, string $adminName): void
    {
        self::admin($tx, 'Pembayaran disetujui', 'Disetujui oleh '.$adminName, 'Pembayaran disetujui admin.', 'success');
        self::userWeb($tx, 'Pembayaran disetujui', self::activeWebBody($tx), 'success');
        self::userTg($tx, self::activeText($tx, 'PEMBAYARAN VIP DISETUJUI'));
    }

    /** Admin menolak -> VIP tidak aktif, alasan dikirim ke user. */
    public static function rejected(Transaction $tx, string $adminName, string $reason): void
    {
        self::admin($tx, 'Pembayaran ditolak', 'Ditolak oleh '.$adminName, 'Alasan: '.$reason, 'danger');
        self::userWeb($tx, 'Pembayaran ditolak', 'Alasan: '.$reason, 'danger');
        self::userTg($tx, self::greeting($tx, '❌', 'Pembayaran VIP kamu ditolak.',
            'Order ID: '.self::e($tx->midtrans_order_id)."\nAlasan: ".self::e($reason)));
    }

    /** User melapor "sudah bayar tapi VIP tidak aktif" -> antrean admin + Telegram topik laporan. */
    public static function issueReported(Transaction $tx, string $message): void
    {
        $detail = 'LAPORAN USER: '.$message;

        // Bell website admin saja; pesan Telegram dikirim terpisah ke topik
        // LAPORAN (thread_issue) supaya tidak tercampur topik payment/error.
        self::bell($tx, 'Laporan masalah pembayaran', $detail, 'warning');
        self::userWeb($tx, 'Laporan kamu diterima', 'Terima kasih. Admin akan memeriksa pembayaranmu.', 'info');

        // Pesan khusus topik "laporan" (TELEGRAM_THREAD_ISSUE).
        self::telegram(
            config('services.telegram.chat_id'),
            "📮 <b>LAPORAN MASALAH PEMBAYARAN</b>\n\n"
            .'Pembayar: '.self::who($tx)."\n"
            .'Email: '.self::e($tx->user?->email)."\n"
            .'Order ID: '.self::e($tx->midtrans_order_id)."\n"
            .'Nominal: Rp '.number_format((float) $tx->amount, 0, ',', '.')."\n"
            .'Status saat ini: '.strtoupper((string) $tx->status)."\n"
            .'Keterangan user: '.self::e($message)."\n\n"
            .'Periksa di dashboard admin: '.route('admin.transactions'),
            config('services.telegram.thread_issue')
        );
    }

    /**
     * Admin mencabut VIP user (tanpa menghapus transaksi) -> bell admin +
     * pesan Telegram topik payment (thread_payment).
     */
    public static function vipRevoked(User $user, ?string $previousUntil, string $adminName): void
    {
        $detail = 'VIP '.$user->username.' dicabut oleh '.$adminName
            .($previousUntil ? ' (berlaku s/d '.$previousUntil.')' : '').'.';

        try {
            foreach (Admin::all() as $admin) {
                $admin->notify(new AdminPaymentNotification([
                    'title' => 'VIP dicabut',
                    'body' => $detail,
                    'level' => 'warning',
                    'url' => route('admin.transactions'),
                ]));
            }
        } catch (\Throwable $e) {
            Log::warning('Notif web admin gagal: '.$e->getMessage());
        }

        self::telegram(
            config('services.telegram.chat_id'),
            "✂️ <b>VIP DICABUT ADMIN</b>\n\n"
            .'User: '.self::e($user->name ?: $user->username).' ('.self::e($user->username).")\n"
            .'Email: '.self::e($user->email)."\n"
            .'Berlaku s/d: '.self::e($previousUntil ?: '-')."\n"
            .'Dicabut oleh: '.self::e($adminName)."\n"
            .'Status sekarang: '.($user->isVip() ? 'VIP' : 'Bukan VIP')."\n\n"
            .'Periksa di dashboard admin: '.route('admin.transactions'),
            config('services.telegram.thread_payment')
        );
    }

    /* ================== internal ================== */

    private static function pkg(Transaction $tx): string
    {
        return 'VIP '.($tx->duration_days ?: 30).' Hari';
    }

    private static function e(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    /** "Nama (username)" pembayar — dipakai pesan Telegram admin. */
    private static function who(Transaction $tx): string
    {
        $user = $tx->user;

        if (! $user) {
            return '-';
        }

        $name = $user->name ?: $user->username;

        return $user->name && $user->username && $user->name !== $user->username
            ? $name.' ('.$user->username.')'
            : $name;
    }

    /** Sapaan umum untuk pesan Telegram user. */
    private static function greeting(Transaction $tx, string $icon, string $headline, string $body): string
    {
        return "{$icon} <b>SCREENED</b>\n\n"
            .'Halo, '.self::e($tx->user?->name)."!\n"
            ."<b>".self::e($headline)."</b>\n\n"
            .$body;
    }

    /** Isi notifikasi bell saat VIP aktif — sertakan masa berlaku + hitung mundur. */
    private static function activeWebBody(Transaction $tx): string
    {
        $user = $tx->user;
        $until = $user?->vip_until;

        $body = 'VIP kamu sudah aktif';

        if ($until) {
            $body .= ' sampai '.$until->translatedFormat('d F Y')
                .' ('.$user->vipCountdownText().')';
        }

        return $body.'.';
    }

    /** Pesan Telegram saat VIP aktif — sertakan sisa masa aktif. */
    private static function activeText(Transaction $tx, string $headline): string
    {
        $user = $tx->user;
        $until = $user?->vip_until;
        $start = $tx->paid_at ?? now();

        $text = "🎉 <b>SCREENED</b>\n\n"
            .'Halo, '.self::e($user?->name)."!\n"
            .'<b>'.$headline."</b>\n\n"
            .'Pembayar: '.self::e(self::who($tx))."\n"
            .'Paket: '.self::pkg($tx)."\n"
            .'Status: Aktif'."\n"
            .'Masa Aktif: '.$start->format('d M Y').' - '.($until ? $until->format('d M Y') : '-');

        if ($user && $until) {
            $text .= "\nSisa waktu: ".self::e($user->vipCountdownText());
        }

        return $text."\n\nSelamat menikmati fitur VIP SCREENED!";
    }

    /**
     * Bell website admin + Telegram grup admin (topik payment).
     * Judul status selalu ikut dalam pesan Telegram supaya mudah dipindai.
     */
    private static function admin(
        Transaction $tx,
        string $title,
        string $statusLabel,
        string $detail,
        string $level = 'info'
    ): void {
        $text = "🔔 <b>SCREENED PAYMENT NOTIFICATION</b>\n"
            .'<b>'.mb_strtoupper($title).'</b>'."\n\n"
            .'Pembayar: '.self::e(self::who($tx))."\n"
            .'Email: '.self::e($tx->user?->email)."\n"
            .'Order ID: '.self::e($tx->midtrans_order_id)."\n"
            .'Nominal: Rp '.number_format((float) $tx->amount, 0, ',', '.')."\n"
            .'Paket: '.self::pkg($tx)."\n"
            .'Status: '.self::e($statusLabel)."\n"
            .'Keterangan: '.self::e($detail)."\n\n"
            .'Silakan periksa transaksi melalui dashboard admin.';

        self::bell($tx, $title, $detail, $level);

        self::telegram(
            config('services.telegram.chat_id'),
            $text,
            config('services.telegram.thread_payment')
        );
    }

    /** Bell website admin saja (tanpa pesan Telegram). */
    private static function bell(Transaction $tx, string $title, string $detail, string $level = 'info'): void
    {
        $body = $tx->midtrans_order_id.' • Rp '.number_format((float) $tx->amount, 0, ',', '.')
            .' • '.self::who($tx).' — '.$detail;

        try {
            foreach (Admin::all() as $admin) {
                $admin->notify(new AdminPaymentNotification([
                    'title' => $title,
                    'body' => $body,
                    'level' => $level,
                    'url' => route('admin.transactions'),
                    'transaction_id' => $tx->id,
                    'order_id' => $tx->midtrans_order_id,
                ]));
            }
        } catch (\Throwable $e) {
            Log::warning('Notif web admin gagal: '.$e->getMessage());
        }
    }

    private static function userWeb(Transaction $tx, string $title, string $body, string $level = 'info'): void
    {
        try {
            $tx->user?->notify(new VipPaymentNotification([
                'title' => $title,
                'body' => $body,
                'level' => $level,
                'url' => route('vip'),
                'transaction_id' => $tx->id,
                'order_id' => $tx->midtrans_order_id,
            ]));
        } catch (\Throwable $e) {
            Log::warning('Notif web user gagal: '.$e->getMessage());
        }
    }

    /** Hanya bila Chat ID sudah diisi DAN diverifikasi admin. */
    private static function userTg(Transaction $tx, string $text): void
    {
        if ($tx->user && $tx->user->telegramLinked()) {
            self::telegram($tx->user->telegram_chat_id, $text);
        }
    }

    /** Kegagalan kirim hanya dicatat di log, tidak mengganggu transaksi. */
    public static function telegram($chatId, string $text, $threadId = null): bool
    {
        $token = config('services.telegram.token');

        if (! $token || ! $chatId) {
            return false;
        }

        try {
            $payload = ['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4096), 'parse_mode' => 'HTML'];
            if ($threadId) {
                $payload['message_thread_id'] = (int) $threadId;
            }

            $res = Http::timeout(5)->post("https://api.telegram.org/bot{$token}/sendMessage", $payload);

            if (! $res->successful()) {
                Log::warning('Telegram gagal: HTTP '.$res->status());
            }

            return $res->successful();
        } catch (\Throwable $e) {
            Log::warning('Telegram error: '.$e->getMessage());

            return false;
        }
    }
}
