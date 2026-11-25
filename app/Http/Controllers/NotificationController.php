<?php

namespace App\Http\Controllers;

use App\Models\Admin;

class NotificationController extends Controller
{
    private function open($notifiable, string $id, string $fallback)
    {
        $n = $notifiable->notifications()->findOrFail($id); // hanya milik sendiri
        $n->markAsRead();

        $url = (string) ($n->data['url'] ?? '');
        $safe = str_starts_with($url, url('/')) || str_starts_with($url, '/');

        return redirect($safe && $url !== '' ? $url : $fallback);
    }

    public function read($id)
    {
        return $this->open(auth()->user(), $id, route('vip'));
    }

    public function readAll()
    {
        auth()->user()->unreadNotifications->markAsRead();

        return back();
    }

    public function adminRead($id)
    {
        return $this->open(Admin::findOrFail(session('admin_id')), $id, route('admin.transactions'));
    }

    public function adminReadAll()
    {
        Admin::findOrFail(session('admin_id'))->unreadNotifications->markAsRead();

        return back();
    }
}