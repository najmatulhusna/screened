<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * Notifikasi pembayaran VIP untuk USER (ditampilkan di bell dashboard user).
 * Hanya channel database -> tidak bergantung pada Telegram/mail.
 */
class VipPaymentNotification extends Notification
{
    /**
     * @param array{title:string,body:string,level?:string,url?:string,transaction_id?:int,order_id?:string} $data
     */
    public function __construct(public array $data)
    {
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'title' => (string) ($this->data['title'] ?? 'Notifikasi pembayaran'),
            'body' => (string) ($this->data['body'] ?? ''),
            'level' => (string) ($this->data['level'] ?? 'info'),
            'url' => (string) ($this->data['url'] ?? route('vip')),
            'transaction_id' => $this->data['transaction_id'] ?? null,
            'order_id' => $this->data['order_id'] ?? null,
        ];
    }
}
