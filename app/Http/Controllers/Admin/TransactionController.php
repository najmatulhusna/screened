<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\PaymentApproval;
use App\Models\Transaction;
use App\Models\User;
use App\Models\VipPackage;
use App\Services\PaymentNotifier;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    /**
     * Halaman kelola VIP: paket VIP, antrean verifikasi (approve/reject),
     * tabel data berlangganan & transaksi (filter status/approval/rentang
     * tanggal, pencarian & pengurutan lewat query string; PAGINATION PER HARI —
     * satu halaman berisi semua transaksi satu tanggal), serta pengaturan
     * Telegram user.
     */
    public function index(Request $request)
    {
        $stats = [
            'success_amount' => (float) Transaction::where('status', Transaction::STATUS_SUCCESS)->sum('amount'),
            'success_count' => Transaction::where('status', Transaction::STATUS_SUCCESS)->count(),
            'pending_count' => Transaction::where('status', Transaction::STATUS_PENDING)->count(),
            'total_count' => Transaction::count(),
            'review_count' => PaymentApproval::where('status', PaymentApproval::STATUS_PENDING)->count(),
            'approved_count' => PaymentApproval::where('status', PaymentApproval::STATUS_APPROVED)->count(),
            'rejected_count' => PaymentApproval::where('status', PaymentApproval::STATUS_REJECTED)->count(),
        ];

        $query = Transaction::with([
            'user',
            'latestApproval',
            'approvals' => fn ($q) => $q->with('admin')->latest('id'),
        ]);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // filter status approval (antrean verifikasi admin)
        $approvalFilter = (string) $request->input('approval', '');

        match ($approvalFilter) {
            'pending' => $query->whereHas(
                'approvals',
                fn ($q) => $q->where('status', PaymentApproval::STATUS_PENDING)
            ),
            'approved' => $query->whereHas(
                'approvals',
                fn ($q) => $q->where('status', PaymentApproval::STATUS_APPROVED)
            ),
            'rejected' => $query->whereHas(
                'approvals',
                fn ($q) => $q->where('status', PaymentApproval::STATUS_REJECTED)
            ),
            'none' => $query->whereDoesntHave('approvals'),
            default => null,
        };

        // filter rentang tanggal transaksi (tanggal_awal & tanggal_akhir):
        // transaksi masuk di rentang [awal 00:00:00 .. akhir 23:59:59]
        $dateFrom = $this->parseDate($request->input('tanggal_awal'));
        $dateTo = $this->parseDate($request->input('tanggal_akhir'));

        if ($dateFrom !== null) {
            $query->where('created_at', '>=', $dateFrom->copy()->startOfDay());
        }

        if ($dateTo !== null) {
            $query->where('created_at', '<=', $dateTo->copy()->endOfDay());
        }

        // pencarian: order ID / username / email
        if ($request->filled('q')) {
            $term = trim((string) $request->q);

            $query->where(function ($w) use ($term) {
                $w->where('midtrans_order_id', 'like', '%'.$term.'%')
                    ->orWhereHas('user', fn ($u) => $u
                        ->where('username', 'like', '%'.$term.'%')
                        ->orWhere('email', 'like', '%'.$term.'%'));
            });
        }

        $sort = $request->input('sort', 'newest');

        // ==== PAGINATION PER HARI ====
        // Tiap halaman = 1 tanggal (semua transaksi hari itu tampil sekaligus),
        // jadi daftar halaman diambil dari tanggal-tanggal yang punya transaksi
        // setelah semua filter (q/status/approval/rentang tanggal) diterapkan.
        $dates = (clone $query)->toBase()
            ->selectRaw('DATE(created_at) as tx_date')
            ->selectRaw('COALESCE(SUM(amount), 0) as day_total')
            ->groupBy('tx_date')
            ->when(
                $sort === 'oldest',
                fn ($q) => $q->orderBy('tx_date'),
                fn ($q) => $sort === 'amount'
                    ? $q->orderByDesc('day_total')   // hari dengan nominal terbesar dulu
                    : $q->orderByDesc('tx_date')     // hari terbaru dulu
            )
            ->pluck('tx_date');

        $totalDays = $dates->count();
        // ?page= di luar rentang (mis. setelah data dihapus) -> tahan di halaman terakhir
        $currentPage = $totalDays > 0
            ? max(1, min((int) $request->input('page', 1), $totalDays))
            : 1;
        $currentDay = $totalDays > 0 ? (string) $dates[$currentPage - 1] : null;

        $rowsQuery = (clone $query);

        if ($currentDay !== null) {
            $rowsQuery->whereRaw('DATE(created_at) = ?', [$currentDay]);
        }

        // urutkan baris di dalam satu hari
        match ($sort) {
            'oldest' => $rowsQuery->orderBy('created_at')->orderBy('id'),
            'amount' => $rowsQuery->orderByDesc('amount')->orderByDesc('id'),
            default => $rowsQuery->orderByDesc('created_at')->orderByDesc('id'),
        };

        $dayRows = $rowsQuery->get();

        // paginator buatan tangan: total = jumlah hari, perPage = 1 (1 hari/halaman)
        $transactions = (new LengthAwarePaginator(
            $dayRows,
            $totalDays,
            1,
            $currentPage,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]
        ))->withQueryString();

        return view('admin.transactions', [
            'stats' => $stats,
            'transactions' => $transactions,
            'currentDay' => $currentDay,
            'packages' => VipPackage::latest()->get(),
            'users' => User::orderByDesc('id')   // user terbaru di atas
                ->get(['id', 'username', 'name', 'email', 'vip_until', 'telegram_chat_id', 'telegram_verified_at']),
        ]);
    }

    /** Data transaksi JSON (dipakai tes/integrasi; halaman memakai tabel server-side). */
    public function apiIndex(Request $request)
    {
        $query = Transaction::with([
            'user',
            'latestApproval.admin',
            'approvals' => fn ($q) => $q->with('admin')->latest('id'),
        ])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        // filter status approval (antrean verifikasi admin)
        $approvalFilter = (string) $request->input('approval', '');

        match ($approvalFilter) {
            'pending' => $query->whereHas(
                'approvals',
                fn ($q) => $q->where('status', PaymentApproval::STATUS_PENDING)
            ),
            'approved' => $query->whereHas(
                'approvals',
                fn ($q) => $q->where('status', PaymentApproval::STATUS_APPROVED)
            ),
            'rejected' => $query->whereHas(
                'approvals',
                fn ($q) => $q->where('status', PaymentApproval::STATUS_REJECTED)
            ),
            'none' => $query->whereDoesntHave('approvals'),
            default => null,
        };

        $rows = $query->get()->map(function (Transaction $transaction) {
            $user = $transaction->user;
            $approval = $transaction->latestApproval;
            $needsCheck = (bool) ($approval && $approval->isPending());

            $history = $transaction->approvals->map(fn (PaymentApproval $a) => [
                'status' => $a->status,
                'label' => $a->statusLabel(),
                'note' => $a->note,
                'source' => $a->source,
                'admin' => $a->actor(),
                'decided_at' => $a->decided_at?->format('d M Y H:i'),
                'created_at' => $a->created_at?->format('d M Y H:i'),
            ])->values();

            return [
                'id' => $transaction->id,
                'username' => $user?->username ?? '-',
                'email' => $user?->email ?? '-',
                'user_name' => $user?->name ?? '-',
                'vip_until' => $user?->isVip() ? $user->vip_until->format('d M Y H:i') : null,
                'amount' => (float) $transaction->amount,
                'duration_days' => $transaction->duration_days,
                'status' => $transaction->status,
                'payment_method' => $transaction->payment_method ?: '-',
                'midtrans_order_id' => $transaction->midtrans_order_id ?: '-',
                'created_at' => $transaction->created_at?->format('d M Y H:i'),
                // kunci urut kronologis (format tampilan "d M Y H:i" tidak bisa diurutkan)
                'created_at_sort' => $transaction->created_at?->toIso8601String(),
                'paid_at' => $transaction->paid_at?->format('d M Y H:i'),
                'expires_at' => $transaction->expires_at?->format('d M Y H:i'),
                'approval_status' => $approval?->status ?? '',
                'approval_label' => $approval?->statusLabel() ?? '—',
                'approval_note' => $approval?->note,
                'approval_source' => $approval?->source,
                'approval_admin' => $approval && $approval->source === 'admin' ? $approval->actor() : null,
                'approval_decided_at' => $approval?->decided_at?->format('d M Y H:i'),
                'needs_check' => $needsCheck,
                'history' => $history,
                'action' => $this->actionButtons($transaction, $needsCheck, $transaction->approvals->isEmpty()),
            ];
        });

        return response()->json(['data' => $rows->values()]);
    }

    /**
     * Tombol aksi per baris:
     *  - Detail  : selalu
     *  - Approve / Reject : hanya bila approval berstatus pending
     *  - Periksa : transaksi belum sukses & belum pernah masuk antrean verifikasi
     *  - Hapus   : selalu
     */
    private function actionButtons(Transaction $transaction, bool $needsCheck, bool $neverReviewed): string
    {
        $html = '<button type="button" class="btn btn-sm btn-outline-info js-detail" '
            .'data-id="'.e($transaction->id).'">'
            .'<i class="bi bi-eye"></i> Detail</button>';

        if ($needsCheck) {
            $html .= ' <form method="POST" action="'.route('admin.payments.approve', $transaction->id).'" class="d-inline">'
                .csrf_field()
                .'<button type="submit" class="btn btn-sm btn-success"'
                .' data-confirm'
                .' data-title="Setujui pembayaran ini?"'
                .' data-text="Sistem akan memverifikasi ke Midtrans lebih dulu. VIP user diaktifkan sesuai durasi transaksi."'
                .' data-submit="Ya, Setujui">'
                .'<i class="bi bi-check2-circle"></i> Approve</button>'
                .'</form>';

            $html .= ' <button type="button" class="btn btn-sm btn-warning js-reject"'
                .' data-id="'.e($transaction->id).'"'
                .' data-order="'.e((string) $transaction->midtrans_order_id).'">'
                .'<i class="bi bi-x-circle"></i> Reject</button>';
        } elseif ($neverReviewed && $transaction->status !== Transaction::STATUS_SUCCESS) {
            $html .= ' <form method="POST" action="'.route('admin.payments.review', $transaction->id).'" class="d-inline">'
                .csrf_field()
                .'<button type="submit" class="btn btn-sm btn-outline-warning"'
                .' data-confirm'
                .' data-title="Masukkan ke antrean verifikasi?"'
                .' data-text="Transaksi ini akan ditandai perlu diperiksa, lalu bisa di-approve atau di-reject."'
                .' data-submit="Ya, Periksa">'
                .'<i class="bi bi-search"></i> Periksa</button>'
                .'</form>';
        }

        $html .= ' <form method="POST" action="'.route('admin.transactions.destroy', $transaction->id).'" class="d-inline">'
            .csrf_field().method_field('DELETE')
            .'<button type="submit" class="btn btn-sm btn-outline-danger"'
            .' data-confirm'
            .' data-title="Hapus transaksi ini?"'
            .' data-text="Transaksi '.e($transaction->midtrans_order_id).' akan dihapus permanen."'
            .' data-submit="Ya, Hapus">'
            .'<i class="bi bi-trash"></i> Hapus</button>'
            .'</form>';

        return $html;
    }

    /** Tambah transaksi manual (pembayaran offline / koreksi data). */
    public function store(Request $request)
    {
        $data = $request->validate([
            'users_id' => 'required|integer|exists:users,id',
            'amount' => 'required|integer|min:1|max:1000000000',
            'duration_days' => 'required|integer|min:1|max:3650',
            'status' => 'required|in:pending,success,failed,expired',
            'payment_method' => 'nullable|string|max:50',
        ]);

        $transaction = Transaction::create([
            'users_id' => $data['users_id'],
            'type' => 'vip',
            'amount' => $data['amount'],
            'duration_days' => $data['duration_days'],
            'status' => $data['status'],
            'payment_method' => $data['payment_method'] ?: 'Manual',
            'midtrans_order_id' => 'MANUAL-' . now()->format('YmdHis') . '-' . strtoupper(substr(uniqid(), -4)),
            'paid_at' => $data['status'] === Transaction::STATUS_SUCCESS ? now() : null,
        ]);

        // transaksi sukses langsung menambah masa aktif VIP user
        if ($transaction->status === Transaction::STATUS_SUCCESS) {
            User::find($transaction->users_id)?->extendVip($transaction->duration_days);
        }

        return back()->with(
            'success',
            'Transaksi manual ditambahkan (' . $transaction->midtrans_order_id . ') — '
            . 'Rp ' . number_format($data['amount'], 0, ',', '.') . ' untuk ' . $data['duration_days'] . ' hari.'
        );
    }

    /**
     * Hapus satu baris transaksi.
     * Transaksi berstatus success = VIP yang pernah diberikan; saat dihapus,
     * status VIP user ikut dicabut (user kehilangan fitur VIP).
     */
    public function destroy($id)
    {
        $transaction = Transaction::findOrFail($id);
        $user = User::find($transaction->users_id);

        // Catat dulu masa aktif VIP sebelum dicabut (untuk pesan notifikasi).
        $wasVip = $transaction->isPaid() && $user && $user->isVip();
        $previousUntil = $wasVip ? $user->vip_until->format('d M Y H:i') : null;

        // Hapus transaksi + anaknya dalam satu transaksi DB.
        // DB produksi lama: FK payment_approvals mungkin belum ON DELETE
        // CASCADE -> baris anak dihapus manual supaya tidak error 1451.
        DB::transaction(function () use ($transaction) {
            PaymentApproval::where('transaction_id', $transaction->id)->delete();

            $transaction->delete();
        });

        // Cabut VIP user setelah transaksi berhasil dihapus.
        if ($wasVip) {
            $user->vip_until = null;
            $user->save();

            PaymentNotifier::vipRevoked($user->fresh(), $previousUntil, $this->actorName());
        }

        $message = 'Transaksi ' . $transaction->midtrans_order_id . ' dihapus.';
        if ($wasVip) {
            $message .= ' Status VIP ' . $user->username . ' ikut dicabut — user tidak lagi VIP.';
        }

        return back()->with('success', $message);
    }

    /**
     * Cabut VIP seorang user TANPA menghapus transaksinya (riwayat pembayaran
     * tetap tersimpan). `users.vip_until` di-set null -> user langsung non-VIP,
     * lalu bell admin + pesan Telegram topik payment dikirim otomatis.
     */
    public function revokeVip($id)
    {
        $user = User::findOrFail($id);

        if (! $user->isVip()) {
            return back()->with('error', 'User ' . $user->username . ' bukan VIP aktif — tidak ada yang dicabut.');
        }

        $previousUntil = $user->vip_until->format('d M Y H:i');

        $user->vip_until = null;
        $user->save();

        PaymentNotifier::vipRevoked($user->fresh(), $previousUntil, $this->actorName());

        return back()->with(
            'success',
            'VIP ' . $user->username . ' dicabut (berlaku s/d ' . $previousUntil . ') — user tidak lagi VIP.'
        );
    }

    /** Nama admin yang sedang login (untuk pesan notifikasi). */
    private function actorName(): string
    {
        return Admin::find(session('admin_id'))?->username ?: 'Admin';
    }

    /**
     * Parse input date type HTML (YYYY-MM-DD) menjadi Carbon.
     * Nilai kosong / format tidak valid diabaikan (null) supaya filter
     * tidak mematikan seluruh daftar transaksi.
     */
    private function parseDate(mixed $value): ?Carbon
    {
        $value = trim((string) $value);

        if ($value === '' || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->startOfDay();
        } catch (\Throwable) {
            return null; // mis. 2026-13-45
        }
    }
}