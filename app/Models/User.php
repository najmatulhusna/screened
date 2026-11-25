<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'username',
        'name',
        'email',
        'password',
        'data',
        'vip_until',
        'telegram_chat_id',
        'telegram_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'vip_until' => 'datetime',
            'telegram_verified_at' => 'datetime',
        ];
    }
    
    public function reviews()
    {
        return $this->hasMany(Review::class, 'users_id');
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'users_id');
    }

    /** Status VIP aktif (masa berlaku belum lewat). */
    public function isVip(): bool
    {
        return $this->vip_until !== null && $this->vip_until->isFuture();
    }

    /**
     * Sisa hari VIP (dihitung per hari kalender).
     * null  = tidak pernah VIP / tidak ada masa aktif
     * 0     = hari terakhir / sudah lewat
     */
    public function vipDaysLeft(): ?int
    {
        if ($this->vip_until === null) {
            return null;
        }

        return (int) max(0, now()->startOfDay()->diffInDays($this->vip_until->copy()->startOfDay(), false));
    }

    /** "12 hari lagi" / "berakhir hari ini" — untuk banner & notifikasi. */
    public function vipCountdownText(): string
    {
        $days = $this->vipDaysLeft();

        if ($days === null) {
            return 'VIP tidak aktif';
        }

        if ($days === 0) {
            return 'berakhir hari ini';
        }

        return $days.' hari lagi';
    }

    /** Tambah masa aktif VIP dari sekarang atau dari expiry lama jika masih berlaku. */
    public function extendVip(int $days): void
    {
        $base = $this->vip_until && $this->vip_until->isFuture()
            ? $this->vip_until->copy()
            : now();

        $this->vip_until = $base->addDays($days);
        $this->save();
    }

    /**
     * Chat ID Telegram sudah diisi & diverifikasi admin?
     * Notifikasi Telegram pribadi HANYA dikirim bila ini true.
     */
    public function telegramLinked(): bool
    {
        return $this->telegram_chat_id !== null
            && $this->telegram_chat_id !== ''
            && $this->telegram_verified_at !== null;
    }

}
