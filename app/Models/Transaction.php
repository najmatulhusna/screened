<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';
    public const STATUS_EXPIRED = 'expired';

    protected $table = 'transactions';

    protected $fillable = [
        'users_id',
        'type',
        'amount',
        'duration_days',
        'status',
        'payment_method',
        'midtrans_order_id',
        'snap_token',
        'paid_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'duration_days' => 'integer',
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'users_id');
    }

    /** Riwayat verifikasi manual (admin approve / reject). FK: payment_approvals.payment_id */
    public function approvals()
    {
        return $this->hasMany(PaymentApproval::class, 'transaction_id');
    }

    public function latestApproval()
    {
        return $this->hasOne(PaymentApproval::class, 'transaction_id')->latestOfMany('id');
    }

    public function hasPendingReview(): bool
    {
        return $this->approvals()
            ->where('status', PaymentApproval::STATUS_PENDING)
            ->exists();
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_SUCCESS;
    }

    /** Status yang ditampilkan ke user (status Midtrans dan approval admin dibedakan). */
    public function userStatus(): array
    {
        $approval = $this->latestApproval;

        if ($this->status === self::STATUS_SUCCESS) {
            return [
                'code' => 'active',
                'class' => 'success',
                'label' => 'Pembayaran berhasil — VIP berhasil diaktifkan',
                'message' => 'Pembayaran terverifikasi dan masa aktif VIP sudah ditambahkan.',
            ];
        }

        if ($approval && $approval->isPending()) {
            return [
                'code' => 'review',
                'class' => 'warning',
                'label' => 'Pembayaran sedang diperiksa admin',
                'message' => 'Kami sedang memeriksa pembayaranmu. VIP aktif setelah disetujui.',
            ];
        }

        if ($approval && $approval->isRejected()) {
            return [
                'code' => 'rejected',
                'class' => 'danger',
                'label' => 'Pembayaran ditolak',
                'message' => 'Alasan: '.$approval->note,
            ];
        }

        if ($this->status === self::STATUS_FAILED) {
            return [
                'code' => 'failed',
                'class' => 'danger',
                'label' => 'Pembayaran gagal',
                'message' => 'Silakan coba lagi.',
            ];
        }

        if ($this->status === self::STATUS_EXPIRED) {
            return [
                'code' => 'expired',
                'class' => 'secondary',
                'label' => 'Pembayaran kedaluwarsa',
                'message' => 'Silakan buat pembayaran baru.',
            ];
        }

        return $this->payment_method
            ? [
                'code' => 'pending',
                'class' => 'info',
                'label' => 'Pembayaran pending',
                'message' => 'Menunggu konfirmasi dari penyedia pembayaran.',
            ]
            : [
                'code' => 'waiting',
                'class' => 'warning',
                'label' => 'Menunggu pembayaran',
                'message' => 'Selesaikan pembayaran agar VIP aktif.',
            ];
    }
}