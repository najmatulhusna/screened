<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Notifications\Notifiable;

class Admin extends Model
{
    /** Admin punya notifikasi database (bell di dashboard) seperti user. */
    use Notifiable;

    protected $table = 'admin';
    protected $fillable = ['username', 'password'];
    protected $hidden = ['password'];

    public function reviews()
    {
        return $this->hasMany(Review::class, 'admin_id');
    }
}