<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SmokeRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['session.driver' => 'array']);
    }

    public function test_vip_page_renders_with_report_button_and_countdown(): void
    {
        $user = User::create([
            'username' => 'vipuser',
            'name' => 'VIP User',
            'email' => 'vip@example.com',
            'password' => Hash::make('password'),
            'data' => '',
            'vip_until' => now()->addDays(12),
        ]);

        $user->transactions()->create([
            'type' => 'vip',
            'amount' => 30000,
            'duration_days' => 30,
            'status' => 'expired',
            'midtrans_order_id' => 'VIP-1-VIPPAGE-TEST',
            'expires_at' => now()->subHour(),
        ]);

        $this->actingAs($user)
            ->get('/vip')
            ->assertOk()
            ->assertSee('Sisa waktu')
            ->assertSee('Pembayaran kedaluwarsa')
            ->assertSee('Laporkan ke Admin');
    }

    public function test_admin_manage_page_renders_with_bulk_delete(): void
    {
        $admin = Admin::create(['username' => 'adm', 'password' => Hash::make('secret')]);

        $this->withSession(['admin_id' => $admin->id])
            ->get('/admin/manage')
            ->assertOk()
            ->assertSee('Hapus Terpilih')
            ->assertSee('bulkDeleteForm');
    }

    public function test_report_endpoint_queues_transaction_and_notifies(): void
    {
        Admin::create(['username' => 'admrep', 'password' => Hash::make('secret')]);

        $user = User::create([
            'username' => 'reporter',
            'name' => 'Reporter',
            'email' => 'reporter@example.com',
            'password' => Hash::make('password'),
            'data' => '',
        ]);

        $tx = $user->transactions()->create([
            'type' => 'vip',
            'amount' => 30000,
            'duration_days' => 30,
            'status' => 'expired',
            'midtrans_order_id' => 'VIP-1-REPORT-TEST',
            'expires_at' => now()->subHour(),
        ]);

        $this->actingAs($user)
            ->post('/payment/report', [
                'order_id' => $tx->midtrans_order_id,
                'message' => 'Sudah transfer QRIS tapi VIP tidak aktif',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('payment_approvals', [
            'transaction_id' => $tx->id,
            'status' => 'pending',
            'source' => 'user',
        ]);

        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => Admin::class,
        ]);
    }
}
