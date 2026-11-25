<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentApproval extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $table = 'payment_approvals';

    protected $fillable = [
        'transaction_id',
        'admin_id',
        'status',
        'note',
        'source',
        'midtrans_order_id',
        'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    public function transaction()
    {
        return $this->belongsTo(
            Transaction::class,
            'transaction_id'
        );
    }

    public function admin()
    {
        return $this->belongsTo(
            Admin::class,
            'admin_id'
        );
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function actor(): string
    {
        return match ($this->source) {
            'admin' => $this->admin?->username ?? 'Admin',
            'user' => 'User (laporan)',
            'system' => 'Sistem',
            default => 'Midtrans/webhook',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'Menunggu verifikasi',
            self::STATUS_APPROVED => 'Disetujui',
            self::STATUS_REJECTED => 'Ditolak',
            default => '—',
        };
    }
}
