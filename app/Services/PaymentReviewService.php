<?php

namespace App\Services;

use App\Models\PaymentApproval;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class PaymentReviewService
{
    /** Sumber yang dikenal tabel: user | admin | system | webhook. */
    private function src(string $source): string
    {
        return in_array($source, ['user', 'admin', 'system'], true) ? $source : 'webhook';
    }

    /** Masukkan transaksi ke antrean admin. false bila sudah antre / sudah final / sudah sukses. */
    public function recordPending(Transaction $tx, string $reason, string $source = 'webhook', ?int $adminId = null): bool
    {
        if ($tx->status === Transaction::STATUS_SUCCESS) {
            return false;
        }

        if (PaymentApproval::where('transaction_id', $tx->id)->exists()) {
            return false; // sudah antre (pending) atau sudah final (approved/rejected)
        }

        PaymentApproval::create([
            'transaction_id' => $tx->id,
            'admin_id' => $source === 'admin' ? $adminId : null,
            'status' => PaymentApproval::STATUS_PENDING,
            'note' => $reason,
            'source' => $this->src($source),
            'midtrans_order_id' => $tx->midtrans_order_id,
        ]);

        return true;
    }

    /** Dipakai callback saat nominal tidak cocok. */
    public function flag(Transaction $tx, string $reason, string $source = 'webhook'): void
    {
        $created = DB::transaction(function () use ($tx, $reason, $source) {
            $fresh = Transaction::whereKey($tx->id)->lockForUpdate()->first();

            return $fresh && $this->recordPending($fresh, $reason, $source);
        });

        if ($created) {
            PaymentNotifier::needsReview($tx->fresh(['user']) ?? $tx, $reason);
        }
    }

    /**
     * User melapor "sudah bayar tapi VIP tidak aktif".
     *
     * - transaksi sukses -> tolak, VIP memang sudah aktif;
     * - selain itu -> masuk antrean verifikasi (bila belum ada) + kabari admin
     *   lewat bell & Telegram (topik laporan, TELEGRAM_THREAD_ISSUE).
     */
    public function reportIssue(Transaction $tx, string $message): array
    {
        if ($tx->status === Transaction::STATUS_SUCCESS) {
            return [false, 'Pembayaran kamu sudah terverifikasi dan VIP sudah aktif.'];
        }

        DB::transaction(function () use ($tx, $message) {
            $fresh = Transaction::whereKey($tx->id)->lockForUpdate()->first();

            if ($fresh && $fresh->status !== Transaction::STATUS_SUCCESS) {
                $this->recordPending($fresh, $message, 'user');
            }
        });

        PaymentNotifier::issueReported($tx->fresh(['user']) ?? $tx, $message);

        return [true, 'Laporan diterima. Admin akan memeriksa pembayaran kamu — terima kasih.'];
    }

    /** Pembayaran terkonfirmasi Midtrans -> tutup antrean yang masih pending. */
    public function closeOnSuccess(Transaction $tx): void
    {
        PaymentApproval::where('transaction_id', $tx->id)
            ->where('status', PaymentApproval::STATUS_PENDING)
            ->update([
                'status' => PaymentApproval::STATUS_APPROVED,
                'source' => 'system',
                'note' => 'Pembayaran terkonfirmasi Midtrans.',
                'decided_at' => now(),
            ]);
    }

    public function requestReview(Transaction $tx, string $adminName, ?int $adminId = null): array
    {
        $created = DB::transaction(function () use ($tx, $adminName, $adminId) {
            $fresh = Transaction::whereKey($tx->id)->lockForUpdate()->first();

            return $fresh && $this->recordPending($fresh, 'Diminta diperiksa oleh admin '.$adminName.'.', 'admin', $adminId);
        });

        if (! $created) {
            return [false, 'Transaksi sudah sukses, sedang diperiksa, atau sudah final.'];
        }

        PaymentNotifier::needsReview($tx->fresh(['user']), 'Diminta diperiksa oleh admin '.$adminName.'.');

        return [true, 'Transaksi dimasukkan ke antrean verifikasi.'];
    }

    /** Approve manual — hanya bila Midtrans sendiri menyatakan dibayar dan nominal cocok. */
    public function approve(Transaction $tx, string $adminName, ?int $adminId = null, ?string $note = null): array
    {
        $locks = app(PaymentLockService::class);
        $lock = $locks->acquire($tx, 'admin:'.$adminName);

        if (! $lock) {
            return [false, 'Transaksi sedang diproses proses lain. Coba lagi sebentar.'];
        }

        $ok = false;
        $msg = '';

        try {
            try {
                $remote = app(MidtransService::class)->getStatus((string) $tx->midtrans_order_id);
            } catch (\Throwable $e) {
                return [false, 'Tidak dapat memverifikasi ke Midtrans: '.$e->getMessage()];
            }

            if (! is_array($remote)) {
                return [false, 'Midtrans tidak mengembalikan data untuk order ini (belum dibayar atau tidak terjangkau). Approve ditolak.'];
            }

            $remoteStatus = $remote['transaction_status'] ?? null;
            if (! in_array($remoteStatus, ['capture', 'settlement'], true)
                || ($remote['fraud_status'] ?? '') === 'deny') {
                return [false, 'Midtrans belum menyatakan pembayaran berhasil (status: '.($remoteStatus ?? '-').'). Approve ditolak.'];
            }
            if (isset($remote['gross_amount']) && (float) $remote['gross_amount'] !== (float) $tx->amount) {
                return [false, 'Nominal di Midtrans tidak sama dengan tagihan. Approve ditolak.'];
            }

            [$ok, $msg] = DB::transaction(function () use ($tx, $adminName, $adminId, $remote, $note) {
                $fresh = Transaction::whereKey($tx->id)->lockForUpdate()->first();

                if (! $fresh) {
                    return [false, 'Transaksi tidak ditemukan.'];
                }
                if ($fresh->status === Transaction::STATUS_SUCCESS) {
                    return [false, 'Transaksi sudah berhasil; VIP tidak diaktifkan ulang.'];
                }

                $approval = PaymentApproval::where('transaction_id', $fresh->id)
                    ->where('status', PaymentApproval::STATUS_PENDING)
                    ->lockForUpdate()->latest('id')->first();

                if (! $approval) {
                    return [false, 'Tidak ada permintaan verifikasi yang menunggu (mungkin sudah final).'];
                }

                $approval->update([
                    'status' => PaymentApproval::STATUS_APPROVED,
                    'admin_id' => $adminId,
                    'source' => 'admin',
                    'note' => $note ?: 'Disetujui oleh '.$adminName.' setelah verifikasi ke Midtrans.',
                    'decided_at' => now(),
                ]);

                $fresh->status = Transaction::STATUS_SUCCESS;
                $fresh->paid_at = $fresh->paid_at ?: now();
                if (! empty($remote['payment_type'])) {
                    $fresh->payment_method = $remote['payment_type'];
                }
                $fresh->save();

                User::find($fresh->users_id)?->extendVip(
                    $fresh->duration_days ?: (int) SettingsService::get('vip_days', 30)
                );

                return [true, 'Pembayaran disetujui, VIP diaktifkan.'];
            });
        } finally {
            $locks->release($lock, $ok ? 'approved' : 'approve gagal/ditolak');
        }

        if ($ok) {
            PaymentNotifier::approved($tx->fresh(['user']), $adminName);
        }

        return [$ok, $msg];
    }

    public function reject(Transaction $tx, string $adminName, string $reason, ?int $adminId = null): array
    {
        $locks = app(PaymentLockService::class);
        $lock = $locks->acquire($tx, 'admin:'.$adminName);

        if (! $lock) {
            return [false, 'Transaksi sedang diproses proses lain. Coba lagi sebentar.'];
        }

        $ok = false;
        $msg = '';

        try {
            [$ok, $msg] = DB::transaction(function () use ($tx, $adminId, $reason) {
                $fresh = Transaction::whereKey($tx->id)->lockForUpdate()->first();

                if (! $fresh || $fresh->status === Transaction::STATUS_SUCCESS) {
                    return [false, 'Transaksi sudah berhasil atau tidak ditemukan; tidak bisa ditolak.'];
                }

                $approval = PaymentApproval::where('transaction_id', $fresh->id)
                    ->where('status', PaymentApproval::STATUS_PENDING)
                    ->lockForUpdate()->latest('id')->first();

                $latest = PaymentApproval::where('transaction_id', $fresh->id)
                    ->lockForUpdate()->latest('id')->first();

                if ($latest && $latest->isRejected()) {
                    return [false, 'Transaksi ini sudah pernah ditolak.'];
                }

                if ($approval) {
                    $approval->update([
                        'status' => PaymentApproval::STATUS_REJECTED,
                        'admin_id' => $adminId,
                        'source' => 'admin',
                        'note' => $reason,
                        'decided_at' => now(),
                    ]);
                } else {
                    // Belum ada di antrean (mis. pembayaran gagal & user belum lapor):
                    // tetap catat penolakan supaya ada jejak di tabel payment_approvals.
                    PaymentApproval::create([
                        'transaction_id' => $fresh->id,
                        'admin_id' => $adminId,
                        'status' => PaymentApproval::STATUS_REJECTED,
                        'source' => 'admin',
                        'note' => $reason,
                        'midtrans_order_id' => $fresh->midtrans_order_id,
                        'decided_at' => now(),
                    ]);
                }

                $fresh->status = Transaction::STATUS_FAILED;
                $fresh->save();

                return [true, 'Pembayaran ditolak.'];
            });
        } finally {
            $locks->release($lock, $ok ? 'rejected' : 'reject gagal');
        }

        if ($ok) {
            PaymentNotifier::rejected($tx->fresh(['user']), $adminName, $reason);
        }

        return [$ok, $msg];
    }
}