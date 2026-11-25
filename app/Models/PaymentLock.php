<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class PaymentLock extends Model
{
    public const TYPE_PAYMENT = 'payment';

    public const TTL_SECONDS = 120;

    protected $table = 'payment_locks';

    protected $fillable = [
        'transaction_id',
        'lock_type',
        'locked_by',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
        ];
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }
}
