<?php

namespace App\Services;

use App\Models\PaymentLock;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PaymentLockService
{
    /** Ambil lock untuk satu transaksi. null = sedang diproses proses lain. */
    public function acquire(Transaction $tx, string $source = 'webhook'): ?PaymentLock
    {
        return DB::transaction(function () use ($tx, $source) {
            // serialisasi akses per transaksi
            Transaction::whereKey($tx->id)->lockForUpdate()->first();

            // buang lock tertinggal (kedaluwarsa, atau tanpa expires_at dan sudah lama)
            PaymentLock::where('transaction_id', $tx->id)
                ->where('lock_type', PaymentLock::TYPE_PAYMENT)
                ->where(function ($q) {
                    $q->where('expires_at', '<=', now())
                        ->orWhere(function ($q2) {
                            $q2->whereNull('expires_at')
                                ->where('created_at', '<=', now()->subSeconds(PaymentLock::TTL_SECONDS));
                        });
                })
                ->delete();

            $busy = PaymentLock::where('transaction_id', $tx->id)
                ->where('lock_type', PaymentLock::TYPE_PAYMENT)
                ->exists();

            if ($busy) {
                return null;
            }

            return PaymentLock::create([
                'transaction_id' => $tx->id,
                'lock_type' => PaymentLock::TYPE_PAYMENT,
                'locked_by' => Str::limit($source.':'.getmypid(), 50, ''),
                'expires_at' => now()->addSeconds(PaymentLock::TTL_SECONDS),
            ]);
        });
    }

    /** Lepas lock (hapus barisnya). Aman dipanggil berulang. */
    public function release(PaymentLock $lock, string $note = ''): void
    {
        PaymentLock::whereKey($lock->id)->delete();
    }
}