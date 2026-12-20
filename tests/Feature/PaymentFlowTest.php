<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\PaymentApproval;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\AdminPaymentNotification;
use App\Notifications\VipPaymentNotification;
use App\Services\PaymentReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Pengujian alur pembayaran VIP (Midtrans webhook + approval admin + notifikasi).
 *
 * Skenario:
 *  1. Pembayaran berhasil (settlement)
 *  2. Pembayaran pending
 *  3. Pembayaran gagal / expired
 *  4. Pending lalu berhasil
 *  5. Admin menyetujui transaksi terverifikasi
 *  6. Admin menolak transaksi (+alasan)
 *  7. Webhook diterima lebih dari sekali (idempoten)
 *  8. Notifikasi Telegram admin terkirim
 *  9. Notifikasi Telegram user terkirim (chat id terverifikasi)
 * 10. Telegram gagal -> transaksi tetap berhasil
 * 11. User biasa mencoba endpoint approval
 * 12. VIP tidak aktif dua kali untuk satu transaksi
 */
class PaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.midtrans.server_key' => 'SB-Mid-server-unit-test',
            'services.midtrans.client_key' => 'SB-Mid-client-unit-test',
            'services.midtrans.is_production' => false,
            'services.telegram.token' => '123456:unit-test-token',
            'services.telegram.chat_id' => '-100999999999',
            'services.telegram.thread_payment' => 2,
        ]);

        // AppServiceProvider memaksa session.driver=cookie di luar local
        // (dibutuhkan di Wasmer) -> pakai driver array selama testing.
        config(['session.driver' => 'array']);

        $this->fakeHttp();
    }

    /* ====================================================================
     |  1. Pembayaran berhasil
     * ================================================================= */

    public function test_settlement_payment_activates_vip_and_sends_website_notification(): void
    {
        $this->makeAdmin();
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))
            ->assertOk();

        $transaction->refresh();
        $user->refresh();

        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->status);
        $this->assertNotNull($transaction->paid_at);
        $this->assertTrue($user->isVip(), 'VIP harus aktif setelah settlement');
        $this->assertSame(now()->addDays(30)->format('Y-m-d'), $user->vip_until->format('Y-m-d'));

        // notifikasi website hanya untuk user pemilik transaksi
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $user->id,
            'type' => VipPaymentNotification::class,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Admin::class,
            'type' => AdminPaymentNotification::class,
        ]);
    }

    /* ====================================================================
     |  2. Pembayaran pending
     * ================================================================= */

    public function test_pending_payment_does_not_activate_vip(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'pending'))
            ->assertOk();

        $transaction->refresh();
        $user->refresh();

        $this->assertSame(Transaction::STATUS_PENDING, $transaction->status);
        $this->assertFalse($user->isVip(), 'Pending tidak boleh memberi VIP');
        $this->assertNull($user->vip_until);
        $this->assertFalse($transaction->hasPendingReview());
    }

    /* ====================================================================
     |  3. Pembayaran gagal / expired
     * ================================================================= */

    public function test_expired_and_denied_payments_do_not_activate_vip(): void
    {
        foreach (['expire', 'deny', 'cancel'] as $midtransStatus) {
            $user = $this->makeUser(['email' => $midtransStatus.'@example.com']);
            $transaction = $this->makeTransaction($user);

            $this->postJson('/payment/callback', $this->signedPayload($transaction, $midtransStatus))
                ->assertOk();

            $transaction->refresh();
            $user->refresh();

            $this->assertSame(Transaction::STATUS_EXPIRED, $transaction->status);
            $this->assertFalse($user->isVip(), "Status {$midtransStatus} tidak boleh memberi VIP");
        }
    }

    /* ====================================================================
     |  4. Pending kemudian berhasil
     * ================================================================= */

    public function test_pending_payment_that_later_settles_activates_vip(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'pending'))->assertOk();
        $this->assertFalse($user->fresh()->isVip());

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))->assertOk();

        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->fresh()->status);
        $this->assertTrue($user->fresh()->isVip());
    }

    public function test_polling_status_endpoint_confirms_payment_via_midtrans_api(): void
    {
        $this->fakeHttp([
            'api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'transaction_status' => 'settlement',
                'payment_type' => 'qris',
                'status_code' => '200',
            ]),
            'api.telegram.org/*' => Http::response(['ok' => true]),
            '*' => Http::response([]),
        ]);

        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->actingAs($user)
            ->getJson('/payment/status/'.$transaction->midtrans_order_id)
            ->assertOk()
            ->assertJson(['status' => Transaction::STATUS_SUCCESS]);

        $this->assertTrue($user->fresh()->isVip());
    }

    /* ====================================================================
     |  5. Admin menyetujui transaksi
     * ================================================================= */

    public function test_admin_can_approve_transaction_that_needs_verification(): void
    {
        // approve WAJIB verifikasi ke Midtrans -> fake endpoint status-nya
        $this->fakeHttp([
            'api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'transaction_status' => 'settlement',
                'payment_type' => 'qris',
                'status_code' => '200',
                'gross_amount' => '30000.00',
            ]),
            'api.telegram.org/*' => Http::response(['ok' => true]),
            '*' => Http::response([]),
        ]);

        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        // masuk antrean verifikasi (mis. nominal tidak cocok / diminta admin)
        $this->withSession(['admin_id' => $admin->id])
            ->post('/admin/payments/'.$transaction->id.'/review', ['reason' => 'Bukti transfer diterima'])
            ->assertRedirect();

        $this->assertTrue($transaction->fresh()->hasPendingReview());

        $this->withSession(['admin_id' => $admin->id])
            ->post('/admin/payments/'.$transaction->id.'/approve', ['note' => 'Sudah dicek di dashboard Midtrans'])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaction->refresh();
        $user->refresh();

        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->status);
        $this->assertTrue($user->isVip(), 'Approve harus mengaktifkan VIP');

        $approval = $transaction->latestApproval;
        $this->assertSame(PaymentApproval::STATUS_APPROVED, $approval->status);
        $this->assertSame($admin->id, $approval->admin_id);
        $this->assertNotNull($approval->decided_at);
        $this->assertSame('Sudah dicek di dashboard Midtrans', $approval->note);

        // tidak boleh diputuskan dua kali
        $vipUntil = $user->vip_until;

        $this->withSession(['admin_id' => $admin->id])
            ->post('/admin/payments/'.$transaction->id.'/approve')
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertTrue($vipUntil->equalTo($user->fresh()->vip_until), 'VIP tidak boleh bertambah dua kali');
    }

    /* ====================================================================
     |  6. Admin menolak transaksi
     * ================================================================= */

    public function test_admin_can_reject_transaction_with_reason_and_user_is_notified(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user, ['status' => Transaction::STATUS_PENDING]);

        // alasan wajib diisi
        $this->withSession(['admin_id' => $admin->id])
            ->post('/admin/payments/'.$transaction->id.'/reject', ['note' => ''])
            ->assertSessionHasErrors('note');

        $this->withSession(['admin_id' => $admin->id])
            ->post('/admin/payments/'.$transaction->id.'/reject', [
                'note' => 'Tidak ada pembayaran masuk pada mutasi bank.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $transaction->refresh();
        $user->refresh();

        $this->assertSame(Transaction::STATUS_FAILED, $transaction->status);
        $this->assertFalse($user->isVip(), 'Reject tidak boleh memberi VIP');

        $approval = $transaction->latestApproval;
        $this->assertSame(PaymentApproval::STATUS_REJECTED, $approval->status);
        $this->assertSame('Tidak ada pembayaran masuk pada mutasi bank.', $approval->note);
        $this->assertSame($admin->id, $approval->admin_id);
        $this->assertNotNull($approval->decided_at);

        // user menerima notifikasi berisi alasan
        $notification = $user->notifications()->where('type', VipPaymentNotification::class)->latest('id')->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('ditolak', strtolower($notification->data['title']));
        $this->assertStringContainsString('mutasi bank', $notification->data['body']);
    }

    public function test_admin_cannot_reject_payment_that_already_succeeded(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user, ['status' => Transaction::STATUS_SUCCESS, 'paid_at' => now()]);

        $this->withSession(['admin_id' => $admin->id])
            ->post('/admin/payments/'.$transaction->id.'/reject', ['note' => 'alasan apa saja'])
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->fresh()->status);
    }

    /* ====================================================================
     |  7 & 12. Webhook duplikat + VIP tidak aktif dua kali
     * ================================================================= */

    public function test_duplicate_webhook_does_not_extend_vip_twice(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $payload = $this->signedPayload($transaction, 'settlement');

        $this->postJson('/payment/callback', $payload)->assertOk();
        $firstVipUntil = $user->fresh()->vip_until;
        $this->assertNotNull($firstVipUntil);

        // webhook yang sama diterima berulang (retry Midtrans)
        $this->postJson('/payment/callback', $payload)->assertOk();
        $this->postJson('/payment/callback', $payload)->assertOk();

        $this->assertTrue(
            $firstVipUntil->equalTo($user->fresh()->vip_until),
            'VIP tidak boleh bertambah karena webhook duplikat'
        );

        // hanya satu approval "close on success" yang dibuat, tidak ada antrean nyangkut
        $this->assertSame(0, PaymentApproval::where('status', PaymentApproval::STATUS_PENDING)->count());
    }

    /* ====================================================================
     |  8. Notifikasi Telegram admin
     * ================================================================= */

    public function test_admin_telegram_notification_is_sent_for_new_payment(): void
    {
        $this->fakeHttp([
            'api.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-test',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-test',
            ]),
            'api.telegram.org/*' => Http::response(['ok' => true]),
            '*' => Http::response([]),
        ]);

        $this->makeAdmin();
        $user = $this->makeUser();

        $this->actingAs($user)->postJson('/checkout', [])->assertOk();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org')
                && str_contains($request['text'] ?? '', 'PEMBAYARAN VIP BARU');
        });

        // notifikasi website admin juga tercatat
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Admin::class,
            'type' => AdminPaymentNotification::class,
        ]);
    }

    /* ====================================================================
     |  9. Notifikasi Telegram user (chat id terverifikasi admin)
     * ================================================================= */

    public function test_user_telegram_notification_is_sent_when_chat_id_verified(): void
    {
        $user = $this->makeUser([
            'telegram_chat_id' => '987654321',
            'telegram_verified_at' => now(),
        ]);
        $transaction = $this->makeTransaction($user);

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))->assertOk();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org')
                && str_contains($request['text'] ?? '', 'PEMBAYARAN VIP BERHASIL')
                && ($request['chat_id'] ?? null) === '987654321';
        });
    }

    public function test_user_telegram_notification_is_not_sent_when_chat_id_unverified(): void
    {
        // chat id diisi tapi belum diverifikasi admin -> jangan kirim ke user
        $user = $this->makeUser(['telegram_chat_id' => '111222333']);
        $transaction = $this->makeTransaction($user);

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))->assertOk();

        $this->assertSame(
            0,
            $this->telegramSentTo('111222333'),
            'Chat ID belum terverifikasi tidak boleh menerima pesan pribadi'
        );
        $this->assertTrue($user->fresh()->isVip());
    }

    /* ====================================================================
     |  10. Telegram gagal -> transaksi tetap berhasil
     * ================================================================= */

    public function test_telegram_failure_does_not_break_payment(): void
    {
        $this->fakeHttp([
            'api.telegram.org/*' => Http::response('{"ok":false,"description":"rate limited"}', 429),
            '*' => Http::response([]),
        ]);

        $user = $this->makeUser(['telegram_chat_id' => '555666777', 'telegram_verified_at' => now()]);
        $transaction = $this->makeTransaction($user);

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))
            ->assertOk();

        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->fresh()->status);
        $this->assertTrue($user->fresh()->isVip(), 'VIP tetap aktif meski Telegram gagal');
    }

    /* ====================================================================
     |  11. User biasa tidak bisa mengakses endpoint approval
     * ================================================================= */

    public function test_regular_user_cannot_approve_payment(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->actingAs($user)
            ->post('/admin/payments/'.$transaction->id.'/approve')
            ->assertRedirect('/admin/login');

        $this->actingAs($user)
            ->post('/admin/payments/'.$transaction->id.'/reject', ['note' => 'saya mau menolak sendiri'])
            ->assertRedirect('/admin/login');

        $transaction->refresh();
        $user->refresh();

        $this->assertSame(Transaction::STATUS_PENDING, $transaction->status);
        $this->assertFalse($user->isVip());
        $this->assertSame(0, PaymentApproval::count());
    }

    public function test_guest_cannot_approve_payment(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->post('/admin/payments/'.$transaction->id.'/approve')
            ->assertRedirect('/admin/login');
    }

    /* ====================================================================
     |  Keamanan webhook & antrean verifikasi
     * ================================================================= */

    public function test_webhook_with_invalid_signature_is_rejected(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $payload = $this->signedPayload($transaction, 'settlement');
        $payload['signature_key'] = str_repeat('0', 128);

        $this->postJson('/payment/callback', $payload)->assertStatus(403);

        $this->assertSame(Transaction::STATUS_PENDING, $transaction->fresh()->status);
        $this->assertFalse($user->fresh()->isVip());
    }

    public function test_amount_mismatch_is_rejected_and_queued_for_manual_review(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user, ['amount' => 30000]);

        $payload = $this->signedPayload($transaction, 'settlement', ['gross_amount' => '1.00']);

        $this->postJson('/payment/callback', $payload)->assertStatus(403);

        $transaction->refresh();

        $this->assertSame(Transaction::STATUS_PENDING, $transaction->status, 'Nominal beda tidak boleh sukses');
        $this->assertFalse($user->fresh()->isVip());
        $this->assertTrue($transaction->hasPendingReview(), 'Masuk antrean verifikasi admin');
    }

    public function test_fraud_challenge_is_queued_for_manual_review_instead_of_auto_success(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $payload = $this->signedPayload($transaction, 'capture', ['fraud_status' => 'challenge']);

        $this->postJson('/payment/callback', $payload)->assertOk();

        $transaction->refresh();

        $this->assertSame(Transaction::STATUS_PENDING, $transaction->status);
        $this->assertFalse($user->fresh()->isVip());
        $this->assertTrue($transaction->hasPendingReview());
    }

    public function test_status_can_only_be_confirmed_once_even_when_webhook_and_poll_race(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        // dua "proses" menerapkan status yang sama secara bergantian
        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))->assertOk();
        $first = $user->fresh()->vip_until;

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))->assertOk();
        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'pending'))->assertOk();

        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->fresh()->status, 'Sukses tidak boleh diturunkan');
        $this->assertTrue($first->equalTo($user->fresh()->vip_until));
    }

    public function test_user_can_only_read_own_notifications(): void
    {
        $owner = $this->makeUser(['email' => 'owner@example.com']);
        $stranger = $this->makeUser(['email' => 'stranger@example.com']);

        $owner->notify(new VipPaymentNotification([
            'title' => 'Milik owner',
            'body' => 'isi notifikasi',
            'level' => 'success',
        ]));

        $notification = $owner->notifications()->first();

        $this->actingAs($stranger)
            ->get('/notifications/'.$notification->id.'/read')
            ->assertNotFound();

        $this->assertNull($notification->fresh()->read_at);

        $this->actingAs($owner)
            ->get('/notifications/'.$notification->id.'/read')
            ->assertRedirect();

        $this->assertNotNull($notification->fresh()->read_at);
    }

    /* ====================================================================
     |  Smoke test view (pastikan halaman ter-compile tanpa error)
     * ================================================================= */

    public function test_kelola_vip_admin_page_renders(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);
        app(PaymentReviewService::class)->flag($transaction, 'Smoke test');

        $this->withSession(['admin_id' => $admin->id])
            ->get('/admin/transactions')
            ->assertOk();

        $this->withSession(['admin_id' => $admin->id])
            ->get('/admin/api/transactions?approval=pending')
            ->assertOk()
            ->assertJsonFragment(['midtrans_order_id' => $transaction->midtrans_order_id]);
    }

    public function test_admin_dashboard_renders(): void
    {
        $admin = $this->makeAdmin();

        $this->withSession(['admin_id' => $admin->id])
            ->get('/admin/dashboard')
            ->assertOk();
    }

    public function test_homepage_renders_for_guest(): void
    {
        $this->get('/')->assertOk();
    }

    /* ====================================================================
     |  Finish URL Snap (harus ke aplikasi, bukan example.com)
     * ================================================================= */

    public function test_checkout_sends_finish_url_pointing_to_payment_done(): void
    {
        $this->fakeHttp([
            'api.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-test',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v2/vtweb/snap-token-test',
            ]),
            'api.telegram.org/*' => Http::response(['ok' => true]),
            '*' => Http::response([]),
        ]);

        $user = $this->makeUser();

        $this->actingAs($user)->postJson('/checkout', [])->assertOk();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.sandbox.midtrans.com/snap/v1/transactions')
                && str_contains((string) ($request['callbacks']['finish'] ?? ''), '/payment/done')
                && str_contains((string) ($request['callbacks']['error'] ?? ''), '/payment/done');
        });
    }

    public function test_payment_done_verifies_status_to_midtrans_before_redirecting(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->fakeHttp([
            'api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'transaction_status' => 'settlement',
                'status_code' => '200',
                'gross_amount' => (string) $transaction->amount,
                'payment_type' => 'qris',
            ]),
            'api.telegram.org/*' => Http::response(['ok' => true]),
            '*' => Http::response([]),
        ]);

        $this->actingAs($user)
            ->withSession(['payment_return_url' => '/vip-page'])
            ->get('/payment/done?order_id='.$transaction->midtrans_order_id
                .'&status_code=200&transaction_status=settlement')
            ->assertRedirect('/vip-page');

        $transaction->refresh();
        $user->refresh();

        $this->assertSame(Transaction::STATUS_SUCCESS, $transaction->status);
        $this->assertTrue($user->isVip(), 'Status diverifikasi Midtrans -> VIP aktif');
    }

    public function test_payment_done_ignores_forged_status_query(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        // Midtrans bilang masih pending -> query "settlement" dari URL harus diabaikan
        $this->fakeHttp([
            'api.sandbox.midtrans.com/v2/*/status' => Http::response([
                'transaction_status' => 'pending',
                'status_code' => '200',
                'gross_amount' => (string) $transaction->amount,
            ]),
            '*' => Http::response([]),
        ]);

        $this->actingAs($user)
            ->get('/payment/done?order_id='.$transaction->midtrans_order_id
                .'&status_code=200&transaction_status=settlement')
            ->assertRedirect('/');

        $this->assertSame(Transaction::STATUS_PENDING, $transaction->refresh()->status);
        $this->assertFalse($user->refresh()->isVip(), 'VIP tidak boleh aktif dari query palsu');
    }

    /* ====================================================================
     |  Routing Telegram: topik payment vs laporan vs error
     * ================================================================= */

    public function test_payment_notification_is_sent_to_payment_thread(): void
    {
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->postJson('/payment/callback', $this->signedPayload($transaction, 'settlement'))
            ->assertOk();

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'api.telegram.org')
                && (int) ($request['message_thread_id'] ?? 0)
                    === (int) config('services.telegram.thread_payment');
        });
    }

    public function test_issue_report_is_sent_to_laporan_thread_and_never_error_thread(): void
    {
        // topik laporan terpisah dari topik error website
        config([
            'services.telegram.thread_issue' => 131,
            'services.telegram.thread_error' => 3,
        ]);

        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user);

        $this->actingAs($user)->post('/payment/report', [
            'order_id' => $transaction->midtrans_order_id,
            'message' => 'Sudah transfer QRIS tapi VIP belum aktif',
        ])->assertRedirect();

        $threads = Http::recorded()
            ->map(fn ($pair) => (int) ($pair[0]['message_thread_id'] ?? 0))
            ->all();

        $this->assertContains(131, $threads, 'Laporan pembayaran harus masuk topik laporan');
        $this->assertNotContains(3, $threads, 'Laporan pembayaran tidak boleh masuk topik error');

        // tetap masuk antrean verifikasi admin
        $this->assertSame(1, PaymentApproval::where('transaction_id', $transaction->id)->count());
    }

    /* ====================================================================
     |  Cabut VIP oleh admin (vip_until -> null, transaksi tetap tersimpan)
     * ================================================================= */

    public function test_admin_revoke_vip_clears_user_and_notifies_payment_thread(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser(['vip_until' => now()->addDays(10)]);
        $transaction = $this->makeTransaction($user, ['status' => Transaction::STATUS_SUCCESS]);

        $this->assertTrue($user->isVip());

        $this->withSession(['admin_id' => $admin->id])
            ->delete('/admin/users/'.$user->id.'/vip')
            ->assertRedirect()
            ->assertSessionHas('success');

        // VIP user hilang, riwayat transaksi tetap ada
        $this->assertNull($user->fresh()->vip_until, 'vip_until harus null setelah dicabut admin');
        $this->assertDatabaseHas('transactions', ['id' => $transaction->id]);

        // bell website admin
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Admin::class,
            'notifiable_id' => $admin->id,
            'type' => AdminPaymentNotification::class,
        ]);

        // Telegram ke topik payment, tidak pernah ke topik error
        $threads = Http::recorded()
            ->map(fn ($pair) => (int) ($pair[0]['message_thread_id'] ?? 0))
            ->all();

        $this->assertContains((int) config('services.telegram.thread_payment'), $threads);
        $this->assertNotContains((int) config('services.telegram.thread_error'), $threads);
    }

    public function test_revoke_vip_is_rejected_when_user_is_not_vip(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser(); // tanpa vip_until

        $this->withSession(['admin_id' => $admin->id])
            ->delete('/admin/users/'.$user->id.'/vip')
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertNull($user->fresh()->vip_until);
        $this->assertSame(0, Http::recorded()->count(), 'Tidak boleh ada notifikasi terkirim');
    }

    public function test_deleting_paid_transaction_still_revokes_vip(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser(['vip_until' => now()->addDays(5)]);
        $transaction = $this->makeTransaction($user, ['status' => Transaction::STATUS_SUCCESS]);

        // anak transaksi (antrean verifikasi) ikut menempel di DB produksi
        PaymentApproval::create([
            'transaction_id' => $transaction->id,
            'status' => PaymentApproval::STATUS_PENDING,
            'source' => 'user',
            'note' => 'Laporan user',
        ]);

        // error 1451 "Cannot delete or update a parent row" tidak boleh terjadi
        $this->withSession(['admin_id' => $admin->id])
            ->delete('/admin/transactions/'.$transaction->id)
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->vip_until, 'Hapus transaksi berbayar harus ikut mencabut VIP');
        $this->assertDatabaseMissing('transactions', ['id' => $transaction->id]);
        $this->assertDatabaseMissing('payment_approvals', ['transaction_id' => $transaction->id]);

        // trigger SQL tetap mencatat jejak penghapusan (log tanpa FK)
        $this->assertDatabaseHas('transaction_log', [
            'transaction_id' => $transaction->id,
            'action' => 'delete',
        ]);
    }

    /* ====================================================================
     |  Urutan terbaru (data berlangganan + daftar notifikasi user)
     * ================================================================= */

    public function test_transactions_api_is_sorted_newest_first_with_sortable_key(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();

        $older = $this->makeTransaction($user, ['midtrans_order_id' => 'VIP-OLDER']);
        $newer = $this->makeTransaction($user, ['midtrans_order_id' => 'VIP-NEWER']);

        // paksa created_at berbeda supaya urutannya jelas
        DB::table('transactions')->where('id', $older->id)
            ->update(['created_at' => now()->subDays(5)]);

        $rows = $this->withSession(['admin_id' => $admin->id])
            ->getJson('/admin/api/transactions')
            ->assertOk()
            ->json('data');

        $this->assertCount(2, $rows);
        $this->assertSame($newer->id, $rows[0]['id'], 'Transaksi terbaru harus di paling atas');
        $this->assertSame($older->id, $rows[1]['id']);

        // kunci urut ISO (bukan format tampilan "d M Y H:i") supaya urutan
        // kronologis benar, bukan alfabetis ("9 Dec" dianggap lebih besar)
        foreach ($rows as $row) {
            $this->assertNotEmpty($row['created_at_sort'] ?? null);
            $parsed = \DateTimeImmutable::createFromFormat(\DateTimeInterface::ATOM, $row['created_at_sort']);
            $this->assertNotFalse($parsed, 'created_at_sort harus berformat ISO8601/ATOM');
        }
    }

    public function test_user_list_on_kelola_vip_page_is_sorted_newest_first(): void
    {
        $admin = $this->makeAdmin();
        $this->makeUser();                        // user lama
        $newest = $this->makeUser();              // user paling baru

        $this->withSession(['admin_id' => $admin->id])
            ->get('/admin/transactions')
            ->assertOk()
            ->assertViewHas('users', function ($users) use ($newest) {
                return $users->first()->id === $newest->id
                    && $users->last()->id !== $newest->id;
            });
    }

    /* ====================================================================
     |  Panel status halaman /vip: sukses tidak ditampilkan, masalah tetap
     * ================================================================= */

    public function test_vip_page_shows_no_success_banner_after_payment(): void
    {
        $user = $this->makeUser(['vip_until' => now()->addDays(30)]);
        $this->makeTransaction($user, ['status' => Transaction::STATUS_SUCCESS]);

        $this->actingAs($user)->get('/vip')
            ->assertOk()
            ->assertDontSee('Pembayaran berhasil — VIP berhasil diaktifkan')
            ->assertDontSee('Pembayaran terverifikasi dan masa aktif VIP sudah ditambahkan.');
    }

    public function test_vip_page_still_shows_problem_panel_with_report_form(): void
    {
        $user = $this->makeUser();
        $this->makeTransaction($user, ['status' => Transaction::STATUS_PENDING]);

        $this->actingAs($user)->get('/vip')
            ->assertOk()
            ->assertSee('Menunggu pembayaran')
            ->assertSee('Laporkan ke Admin');
    }

    /* ====================================================================
     |  Dropdown notifikasi: tebal utk belum dibaca + ruang samping kiri-kanan
     * ================================================================= */

    public function test_user_notification_dropdown_marks_unread_bold_with_side_padding(): void
    {
        $user = $this->makeUser();

        $user->notify(new VipPaymentNotification([
            'title' => 'Notif Baru Belum Dibaca', 'body' => 'Isi notif baru',
            'level' => 'info', 'url' => route('vip'),
        ]));
        $user->notify(new VipPaymentNotification([
            'title' => 'Notif Lama Sudah Dibaca', 'body' => 'Isi notif lama',
            'level' => 'info', 'url' => route('vip'),
        ]));

        // yang lama sudah dibaca
        $user->notifications()->orderBy('id')->first()->update(['read_at' => now()]);

        $html = $this->actingAs($user)->get('/vip')->assertOk()->getContent();

        $this->assertStringContainsString('Notif Baru Belum Dibaca', $html);
        $this->assertStringContainsString('Notif Lama Sudah Dibaca', $html);

        // hanya notifikasi yang BELUM dibaca yang tampil tebal
        $this->assertSame(
            1,
            substr_count($html, 'dropdown-item px-4 fw-semibold'),
            'Hanya notifikasi yang belum dibaca yang boleh tebal'
        );

        // item notifikasi & tombol punya ruang samping kiri-kanan (px-4)
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'dropdown-item px-4'));
        $this->assertGreaterThanOrEqual(1, substr_count($html, 'dropdown-header px-4'));
        $this->assertStringContainsString('dropdown-item text-center px-4', $html);
        $this->assertStringContainsString('Tandai semua sudah dibaca', $html);
    }

    public function test_admin_notification_dropdown_marks_unread_bold_with_side_padding(): void
    {
        $admin = $this->makeAdmin();

        $admin->notify(new AdminPaymentNotification([
            'title' => 'Pembayaran masuk', 'body' => 'Order VIP-1', 'level' => 'info',
        ]));
        $admin->notify(new AdminPaymentNotification([
            'title' => 'Pembayaran lama', 'body' => 'Order VIP-0', 'level' => 'info',
        ]));

        $admin->notifications()->orderBy('id')->first()->update(['read_at' => now()]);

        $html = $this->withSession(['admin_id' => $admin->id])
            ->get('/admin/transactions')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Pembayaran masuk', $html);
        $this->assertStringContainsString('Pembayaran lama', $html);
        $this->assertSame(1, substr_count($html, 'dropdown-item px-4 fw-semibold'));
        $this->assertGreaterThanOrEqual(2, substr_count($html, 'dropdown-item px-4'));
        $this->assertStringContainsString('dropdown-item text-center px-4', $html);
    }

    /* ====================================================================
     |  Data Berlangganan & Transaksi: tabel rapi render server-side
     * ================================================================= */

    public function test_transactions_table_is_server_rendered_without_datatables(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $transaction = $this->makeTransaction($user, ['status' => Transaction::STATUS_SUCCESS]);

        $html = $this->withSession(['admin_id' => $admin->id])
            ->get('/admin/transactions')
            ->assertOk()
            ->getContent();

        // tabel + kontrol filter ada, barisnya dirender langsung oleh server
        $this->assertStringContainsString('id="txTable"', $html);
        $this->assertStringContainsString('Data Berlangganan &amp; Transaksi', $html);
        $this->assertStringContainsString('name="q"', $html);
        $this->assertStringContainsString('name="approval"', $html);
        $this->assertStringContainsString('name="status"', $html);
        $this->assertStringContainsString('name="sort"', $html);
        $this->assertStringContainsString($transaction->midtrans_order_id, $html);
        $this->assertStringContainsString($user->email, $html);

        // tabel DataTables & jQuery sudah tidak dipakai
        $this->assertStringNotContainsString('jquery.dataTables', $html);
        $this->assertStringNotContainsString('code.jquery.com', $html);

        // API JSON tetap tersedia untuk integrasi/tes
        $row = $this->withSession(['admin_id' => $admin->id])
            ->getJson('/admin/api/transactions')
            ->assertOk()
            ->json('data')[0];

        $this->assertSame($transaction->id, $row['id']);
        $this->assertStringContainsString('js-detail', $row['action']);
    }

    public function test_transactions_table_filters_by_status_and_search(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();
        $success = $this->makeTransaction($user, ['status' => Transaction::STATUS_SUCCESS]);
        $this->makeTransaction($user, ['status' => Transaction::STATUS_PENDING]);

        $session = ['admin_id' => $admin->id];

        // filter status=success -> hanya transaksi sukses yang tampil
        $this->withSession($session)
            ->get('/admin/transactions?status=success')
            ->assertOk()
            ->assertSee($success->midtrans_order_id)
            ->assertDontSee($this->pendingOrderId($user), false);

        // pencarian order ID -> hanya baris yang cocok
        $this->withSession($session)
            ->get('/admin/transactions?q='.urlencode($success->midtrans_order_id))
            ->assertOk()
            ->assertSee($success->midtrans_order_id);

        // pencarian yang tidak cocok -> empty state
        $this->withSession($session)
            ->get('/admin/transactions?q=tidak-ada-order-begini')
            ->assertOk()
            ->assertSee('Transaksi tidak ditemukan.');
    }

    public function test_transactions_table_filters_by_date_range(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();

        $old = $this->makeTransaction($user, ['midtrans_order_id' => 'VIP-DATE-OLD']);
        $new = $this->makeTransaction($user, ['midtrans_order_id' => 'VIP-DATE-NEW']);

        // created_at tidak mass-assignable -> set langsung lewat query builder
        DB::table('transactions')->where('id', $old->id)
            ->update(['created_at' => '2026-01-10 10:00:00']);
        DB::table('transactions')->where('id', $new->id)
            ->update(['created_at' => '2026-06-15 10:00:00']);

        $session = ['admin_id' => $admin->id];

        // rentang Januari -> hanya transaksi lama yang tampil
        $this->withSession($session)
            ->get('/admin/transactions?tanggal_awal=2026-01-01&tanggal_akhir=2026-01-31')
            ->assertOk()
            ->assertSee($old->midtrans_order_id)
            ->assertDontSee($new->midtrans_order_id, false);

        // awal = akhir (hari yang sama) -> tetap masuk (s.d. 23:59:59)
        $this->withSession($session)
            ->get('/admin/transactions?tanggal_awal=2026-06-15&tanggal_akhir=2026-06-15')
            ->assertOk()
            ->assertSee($new->midtrans_order_id)
            ->assertDontSee($old->midtrans_order_id, false);

        // rentang tanpa data -> empty state, tombol Reset tetap ada
        $this->withSession($session)
            ->get('/admin/transactions?tanggal_awal=2027-01-01&tanggal_akhir=2027-01-31')
            ->assertOk()
            ->assertSee('Transaksi tidak ditemukan.')
            ->assertSee('Reset');

        // input date & keterangannya dirender di form filter
        $html = $this->withSession($session)
            ->get('/admin/transactions?tanggal_awal=2026-01-01&tanggal_akhir=2026-01-31')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('type="date" name="tanggal_awal" value="2026-01-01"', $html);
        $this->assertStringContainsString('type="date" name="tanggal_akhir" value="2026-01-31"', $html);
    }

    public function test_transactions_table_paginates_one_day_per_page(): void
    {
        $admin = $this->makeAdmin();
        $user = $this->makeUser();

        // 3 hari berbeda, masing-masing 2 transaksi
        foreach (['2026-12-18', '2026-12-19', '2026-12-20'] as $day) {
            for ($i = 0; $i < 2; $i++) {
                $tx = $this->makeTransaction($user, ['midtrans_order_id' => 'VIP-DAY-' . $day . '-' . $i]);

                // created_at tidak mass-assignable -> set langsung lewat query builder
                DB::table('transactions')->where('id', $tx->id)
                    ->update(['created_at' => $day . ' 10:0' . $i . ':00']);
            }
        }

        $session = ['admin_id' => $admin->id];

        // halaman 1 = hari terbaru (20 Des) -> semua transaksi hari itu sekaligus
        $page1 = $this->withSession($session)
            ->get('/admin/transactions')
            ->assertOk()
            ->getContent();

        $this->assertSame(2, substr_count($page1, 'js-detail"'), 'Satu halaman = satu hari (2 transaksi)');
        $this->assertStringContainsString('VIP-DAY-2026-12-20-0', $page1);
        $this->assertStringNotContainsString('VIP-DAY-2026-12-19-', $page1);
        $this->assertStringContainsString('class="pagination"', $page1);
        $this->assertStringContainsString('Hari ke-1 dari 3', $page1);
        $this->assertStringContainsString('2 transaksi pada hari ini', $page1);

        // halaman 2 = hari sebelumnya
        $page2 = $this->withSession($session)
            ->get('/admin/transactions?page=2')
            ->assertOk()
            ->getContent();

        $this->assertSame(2, substr_count($page2, 'js-detail"'), 'Halaman 2 berisi hari kedua');
        $this->assertStringContainsString('VIP-DAY-2026-12-19-0', $page2);
        $this->assertStringNotContainsString('VIP-DAY-2026-12-20-', $page2);
        $this->assertStringNotContainsString('VIP-DAY-2026-12-18-', $page2);
        $this->assertStringContainsString('Hari ke-2 dari 3', $page2);

        // halaman 3 = hari terlama
        $page3 = $this->withSession($session)
            ->get('/admin/transactions?page=3')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('VIP-DAY-2026-12-18-0', $page3);
        $this->assertStringContainsString('Hari ke-3 dari 3', $page3);

        // ?page= di luar rentang -> ditahan di hari terakhir, tidak error
        $this->withSession($session)
            ->get('/admin/transactions?page=99')
            ->assertOk()
            ->assertSee('VIP-DAY-2026-12-18-0')
            ->assertSee('Hari ke-3 dari 3');

        // filter tetap berlaku pada pagination per hari (hanya hari dgn transaksi sukses)
        $this->withSession($session)
            ->get('/admin/transactions?status=failed')
            ->assertOk()
            ->assertSee('Transaksi tidak ditemukan.');
    }

    /* ====================================================================
     |  transaction_log (trigger SQL pada tabel transactions)
     * ================================================================= */

    public function test_transaction_log_trigger_records_insert_update_and_delete(): void
    {
        $user = $this->makeUser();
        $tx = $this->makeTransaction($user, [
            'amount' => 15000,
            'status' => Transaction::STATUS_PENDING,
        ]);

        // INSERT -> 1 baris log berisi isi baris (tanpa old_data)
        $insert = DB::table('transaction_log')
            ->where('transaction_id', $tx->id)
            ->where('action', 'insert')
            ->first();

        $this->assertNotNull($insert, 'INSERT pada transactions harus tercatat di transaction_log');
        $this->assertNull($insert->old_data);

        $inserted = $this->normalizeSnapshot(json_decode((string) $insert->new_data, true));
        $this->assertSame('pending', $inserted['status']);
        $this->assertSame((int) $tx->id, (int) $inserted['id']);

        // semua kolom transaksi ikut tersalin persis (id, users_id, pembayaran,
        // durasi, midtrans_order_id, metode, waktu, dst.)
        $asli = $this->transactionSnapshot($tx->id);
        ksort($asli);
        ksort($inserted);
        $this->assertSame($asli, $inserted, 'Log INSERT harus berisi semua kolom transaksi, sama persis');

        // UPDATE -> snapshot lama & baru berbeda
        $tx->update(['status' => Transaction::STATUS_SUCCESS]);

        $update = DB::table('transaction_log')
            ->where('transaction_id', $tx->id)
            ->where('action', 'update')
            ->first();

        $this->assertNotNull($update, 'UPDATE pada transactions harus tercatat di transaction_log');

        $before = $this->normalizeSnapshot(json_decode((string) $update->old_data, true));
        $after = $this->normalizeSnapshot(json_decode((string) $update->new_data, true));

        $this->assertSame('pending', $before['status'], 'old_data = status sebelum perubahan');
        $this->assertSame('success', $after['status'], 'new_data = status sesudah perubahan');
        $this->assertSame(15000.0, (float) $after['amount']);

        // new_data = isi transaksi sesudah diubah, sama persis semua kolomnya
        $sesudah = $this->transactionSnapshot($tx->id);
        ksort($sesudah);
        ksort($after);
        $this->assertSame($sesudah, $after, 'Log UPDATE (new_data) harus sama persis dengan transaksi sesudah diubah');

        // DELETE -> jejak penghapusan tetap ada walau baris transaksinya hilang
        $tx->delete();

        $this->assertDatabaseMissing('transactions', ['id' => $tx->id]);

        $delete = DB::table('transaction_log')
            ->where('transaction_id', $tx->id)
            ->where('action', 'delete')
            ->first();

        $this->assertNotNull($delete, 'Jejak hapus harus tetap tersimpan (transaction_log tanpa FK)');
        $this->assertSame('success', json_decode((string) $delete->old_data, true)['status']);
        $this->assertNull($delete->new_data);
    }

    public function test_payment_locks_table_is_replaced_by_transaction_log(): void
    {
        $this->assertTrue(Schema::hasTable('transaction_log'));
        $this->assertFalse(Schema::hasTable('payment_locks'), 'payment_locks sudah digantikan transaction_log');
    }

    public function test_transaction_log_backfills_transactions_created_before_triggers(): void
    {
        $user = $this->makeUser();
        $tx = $this->makeTransaction($user, [
            'amount' => 45000,
            'status' => Transaction::STATUS_SUCCESS,
        ]);

        // Skema dibuat tanpa guard, jadi tabel dibuang dulu untuk mensimulasikan
        // database yang belum punya transaction_log (baris log ikut hilang,
        // transaksinya tetap ada -> persis kondisi "transaksi sebelum trigger")
        Schema::drop('transaction_log');

        $migration = include database_path('migrations/2026_12_20_000001_transaction_log.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('transaction_log'));

        $rows = DB::table('transaction_log')
            ->where('transaction_id', $tx->id)
            ->where('action', 'insert')
            ->get();

        $this->assertCount(1, $rows, 'Transaksi lama harus dapat tepat 1 baris log insert');

        $row = $rows->first();
        $this->assertNull($row->old_data);

        $log = $this->normalizeSnapshot(json_decode((string) $row->new_data, true));
        ksort($log);

        // SEMUA kolom transaksi ikut tersalin & nilainya sama persis:
        // id, users_id, type, amount (pembayaran), duration_days (durasi),
        // status, payment_method, midtrans_order_id, snap_token, paid_at,
        // expires_at, created_at, updated_at
        $asli = $this->transactionSnapshot($tx->id);
        ksort($asli);

        $this->assertSame($asli, $log, 'new_data harus sama persis dengan isi baris transaksi');
        $this->assertSame('success', $log['status']);
        $this->assertSame(
            $tx->created_at->toDateTimeString(),
            substr((string) $row->created_at, 0, 19),
            'Waktu log = waktu transaksi dibuat'
        );

        // backfill tidak menggandakan: 1 transaksi lama = tepat 1 baris insert,
        // dan seluruh transaksi lain tetap punya log (baru 1 baris each)
        $this->assertSame(
            DB::table('transactions')->count(),
            DB::table('transaction_log')->where('action', 'insert')->count(),
            'Setiap transaksi harus punya tepat 1 baris log insert (tanpa duplikat)'
        );
    }

    /** Order ID transaksi pending milik user (untuk memastikan tidak ikut tampil). */
    private function pendingOrderId(User $user): string
    {
        return Transaction::where('users_id', $user->id)
            ->where('status', Transaction::STATUS_PENDING)
            ->value('midtrans_order_id');
    }

    /**
     * Samakan tipe snapshot JSON dengan isi baris transaksi supaya bisa
     * dibandingkan langsung: id/users_id/durasi -> int, amount -> float
     * (MySQL mengembalikan decimal sebagai float, SQLite sebagai int).
     */
    private function normalizeSnapshot(array $data): array
    {
        foreach (['id', 'users_id', 'duration_days'] as $column) {
            if (array_key_exists($column, $data) && $data[$column] !== null) {
                $data[$column] = (int) $data[$column];
            }
        }

        if (array_key_exists('amount', $data) && $data['amount'] !== null) {
            $data['amount'] = (float) $data['amount'];
        }

        return $data;
    }

    /** Isi baris transaksi (tipe disamakan) untuk dibandingkan dengan log. */
    private function transactionSnapshot(int $id): array
    {
        return $this->normalizeSnapshot(
            (array) DB::table('transactions')->where('id', $id)->first()
        );
    }

    /* ====================================================================
     |  HELPERS
     * ================================================================= */

    /**
     * Pasang Http::fake dengan pola tertentu.
     *
     * Factory HARUS diganti baru: Factory::fake() hanya MENAMBAH stub pada
     * koleksi yang sudah ada, sehingga stub catch-all dari setUp() akan
     * menang lebih dulu dan stub spesifik tes ini tidak pernah terpakai.
     */
    private function fakeHttp(array $patterns = []): void
    {
        Http::swap(new HttpFactory());
        Http::fake($patterns ?: ['*' => Http::response([])]);
    }

    private function makeUser(array $attributes = []): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create(array_merge([
            'username' => 'user'.$sequence,
            'name' => 'User '.$sequence,
            'email' => 'user'.$sequence.'@example.com',
            'password' => Hash::make('password'),
            'data' => '',
        ], $attributes));
    }

    private function makeAdmin(): Admin
    {
        return Admin::create([
            'username' => 'adminunit',
            'password' => Hash::make('secret'),
        ]);
    }

    private function makeTransaction(User $user, array $attributes = []): Transaction
    {
        static $sequence = 0;
        $sequence++;

        return Transaction::create(array_merge([
            'users_id' => $user->id,
            'type' => 'vip',
            'amount' => 30000,
            'duration_days' => 30,
            'status' => Transaction::STATUS_PENDING,
            'payment_method' => null,
            'midtrans_order_id' => 'VIP-'.$user->id.'-TEST-'.$sequence,
            'expires_at' => now()->addMinutes(30),
        ], $attributes));
    }

    /** Jumlah pesan Telegram yang dikirim ke chat id tertentu. */
    private function telegramSentTo(string $chatId): int
    {
        return Http::recorded()->filter(function ($pair) use ($chatId) {
            $request = $pair[0];

            return str_contains($request->url(), 'api.telegram.org')
                && (string) ($request['chat_id'] ?? '') === $chatId;
        })->count();
    }

    /** Payload notifikasi Midtrans dengan signature_key yang valid. */
    private function signedPayload(Transaction $transaction, string $midtransStatus, array $extra = []): array
    {
        $statusCode = $extra['status_code'] ?? '200';
        $grossAmount = $extra['gross_amount'] ?? (string) $transaction->amount;

        $payload = array_merge([
            'transaction_time' => now()->toDateTimeString(),
            'transaction_status' => $midtransStatus,
            'status_code' => $statusCode,
            'status_message' => 'midtrans notification',
            'order_id' => $transaction->midtrans_order_id,
            'gross_amount' => $grossAmount,
            'payment_type' => 'qris',
            'signature_key' => hash(
                'sha512',
                $transaction->midtrans_order_id.$statusCode.$grossAmount.config('services.midtrans.server_key')
            ),
        ], $extra);

        // extra bisa mengubah field yang masuk hitungan signature -> hitung ulang
        if (isset($extra['gross_amount']) || isset($extra['status_code'])) {
            $payload['signature_key'] = hash(
                'sha512',
                $payload['order_id'].$payload['status_code'].$payload['gross_amount'].config('services.midtrans.server_key')
            );
        }

        return $payload;
    }
}
