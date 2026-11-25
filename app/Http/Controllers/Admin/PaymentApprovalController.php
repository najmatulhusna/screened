<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentNotifier;
use App\Services\PaymentReviewService;
use Illuminate\Http\Request;

class PaymentApprovalController extends Controller
{
    private function adminName(): string
    {
        return Admin::find(session('admin_id'))?->username ?? 'Admin';
    }

    private function adminId(): ?int
    {
        return session('admin_id') ? (int) session('admin_id') : null;
    }

    private function back(array $result)
    {
        return back()->with($result[0] ? 'success' : 'error', $result[1]);
    }

    public function approve(Request $request, $id)
    {
        $tx = Transaction::findOrFail($id);
        $note = trim((string) $request->input('note', ''));

        return $this->back(app(PaymentReviewService::class)->approve(
            $tx,
            $this->adminName(),
            $this->adminId(),
            $note !== '' ? $note : null
        ));
    }

    public function reject(Request $request, $id)
    {
        $data = $request->validate(['note' => 'required|string|min:3|max:500']);
        $tx = Transaction::findOrFail($id);

        return $this->back(app(PaymentReviewService::class)->reject($tx, $this->adminName(), $data['note'], $this->adminId()));
    }

    public function requestReview($id)
    {
        $tx = Transaction::findOrFail($id);

        return $this->back(app(PaymentReviewService::class)->requestReview($tx, $this->adminName(), $this->adminId()));
    }

    /** Admin memverifikasi Chat ID Telegram user. */
    public function updateTelegram(Request $request, $id)
    {
        $data = $request->validate(['telegram_chat_id' => ['nullable', 'regex:/^-?\d{1,30}$/']]);
        $user = User::findOrFail($id);

        $chat = $data['telegram_chat_id'] ?? null;
        $user->telegram_chat_id = $chat ?: null;
        $user->telegram_verified_at = $chat ? now() : null;
        $user->save();

        if (! $chat) {
            return back()->with('success', 'Telegram '.$user->username.' dilepas.');
        }

        $sent = PaymentNotifier::telegram($chat, '✅ Akun Telegram kamu terhubung ke SCREENED. Notifikasi pembayaran VIP akan dikirim ke sini.');

        return back()->with($sent ? 'success' : 'error',
            $sent ? 'Chat ID disimpan & pesan tes terkirim.' : 'Chat ID disimpan, tetapi pesan tes gagal terkirim (user belum menekan Start di bot?).');
    }
}