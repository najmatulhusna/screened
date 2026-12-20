@extends('layouts.adminlte')

@section('title', 'Kelola VIP - SCREENED')

@section('content')
<div class="container-fluid">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <h1 class="h3 mb-0">Kelola VIP</h1>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addTxModal">
            <i class="bi bi-plus-circle"></i> Tambah VIP
        </button>
    </div>

    @if($errors->any())
        <div class="alert alert-danger py-2 small">
            <i class="bi bi-exclamation-triangle-fill"></i>
            {{ $errors->first() }}
        </div>
    @endif

    {{-- ============ RINGKASAN ============ --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-xl">
            <div class="info-box">
                <span class="info-box-icon bg-success"><i class="bi bi-cash-stack"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Pendapatan VIP</span>
                    <span class="info-box-number">Rp {{ number_format($stats['success_amount'], 0, ',', '.') }}</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="info-box">
                <span class="info-box-icon bg-primary"><i class="bi bi-check2-circle"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Berhasil</span>
                    <span class="info-box-number">{{ $stats['success_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="info-box">
                <span class="info-box-icon bg-warning"><i class="bi bi-hourglass-split"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Pending</span>
                    <span class="info-box-number">{{ $stats['pending_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="info-box">
                <span class="info-box-icon bg-orange"><i class="bi bi-search"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Perlu Verifikasi</span>
                    <span class="info-box-number">{{ $stats['review_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-xl">
            <div class="info-box">
                <span class="info-box-icon bg-secondary"><i class="bi bi-receipt"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Total Transaksi</span>
                    <span class="info-box-number">{{ $stats['total_count'] }}</span>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ PAKET VIP (harga + masa berlaku, bisa ditambah & dihapus) ============ --}}
    <div class="card shadow-sm mb-4">
        <div class="card-header py-2">
            <h3 class="card-title h6 mb-0"><i class="bi bi-gem"></i> Paket VIP — tambah &amp; hapus paket</h3>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="table-responsive">
                        <table class="table table-sm table-striped align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Nama Paket</th>
                                    <th>Harga</th>
                                    <th>Berlaku</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($packages as $package)
                                    <tr>
                                        <td class="fw-semibold">{{ $package->name }}</td>
                                        <td>Rp {{ number_format($package->price, 0, ',', '.') }}</td>
                                        <td><span class="badge text-bg-dark">{{ $package->duration_days }} hari</span></td>
                                        <td class="text-end">
                                            <form method="POST" action="{{ route('admin.packages.destroy', $package->id) }}" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                                    data-confirm
                                                    data-title="Hapus paket ini?"
                                                    data-text="Paket &quot;{{ $package->name }}&quot; akan dihapus dari daftar pembelian."
                                                    data-submit="Ya, Hapus">
                                                    <i class="bi bi-trash"></i> Hapus
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-body-secondary py-3">
                                            Belum ada paket VIP. Tambahkan paket di samping —
                                            halaman VIP memakai paket yang dibuat di sini.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="col-lg-5">
                    <form method="POST" action="{{ route('admin.packages.store') }}" class="border rounded p-3 h-100 bg-body-secondary">
                        @csrf
                        <h4 class="h6 fw-semibold mb-3"><i class="bi bi-plus-square"></i> Tambah Paket</h4>

                        <div class="mb-2">
                            <label class="form-label" for="pkg_name">Nama paket</label>
                            <input type="text" name="name" id="pkg_name" class="form-control @error('name') is-invalid @enderror"
                                value="{{ old('name') }}" maxlength="60" placeholder="VIP Bulanan" required>
                            @error('name')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="row g-2">
                            <div class="col-6">
                                <label class="form-label" for="pkg_price">Harga (Rp)</label>
                                <input type="number" name="price" id="pkg_price" class="form-control @error('price') is-invalid @enderror"
                                    value="{{ old('price') }}" min="1000" step="1000" placeholder="30000" required>
                                @error('price')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="pkg_days">Berlaku (hari)</label>
                                <input type="number" name="duration_days" id="pkg_days" class="form-control @error('duration_days') is-invalid @enderror"
                                    value="{{ old('duration_days') }}" min="1" max="3650" placeholder="30" required>
                                @error('duration_days')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm w-100 mt-3">
                            <i class="bi bi-plus-lg"></i> Tambahkan Paket
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- ============ DATA BERLANGGANAN & TRANSAKSI (tabel rapi, render server) ============ --}}
    <div class="card shadow-sm mb-4">
        <div class="card-header py-2">
            <h3 class="card-title h6 mb-0"><i class="bi bi-people"></i> Data Berlangganan &amp; Transaksi</h3>
            <div class="card-tools">
                <form method="GET" action="{{ route('admin.transactions') }}" class="d-flex flex-wrap gap-2">
                    <input type="search" name="q" value="{{ request('q') }}" class="form-control form-control-sm"
                        style="max-width: 190px;" placeholder="Cari user / order ID">
                    <input type="date" name="tanggal_awal" value="{{ request('tanggal_awal') }}"
                        class="form-control form-control-sm" style="max-width: 155px;"
                        aria-label="Tanggal awal" title="Tanggal awal" onchange="this.form.submit()">
                    <input type="date" name="tanggal_akhir" value="{{ request('tanggal_akhir') }}"
                        class="form-control form-control-sm" style="max-width: 155px;"
                        aria-label="Tanggal akhir" title="Tanggal akhir" onchange="this.form.submit()">
                    <select name="approval" class="form-select form-select-sm" style="max-width: 190px;"
                        onchange="this.form.submit()">
                        <option value="">Semua Approval</option>
                        @foreach(['pending' => 'Menunggu Verifikasi', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'none' => 'Tanpa Approval'] as $value => $label)
                            <option value="{{ $value }}" @selected(request('approval') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="status" class="form-select form-select-sm" style="max-width: 150px;"
                        onchange="this.form.submit()">
                        <option value="">Semua Status</option>
                        @foreach(['pending', 'success', 'failed', 'expired'] as $statusOption)
                            <option value="{{ $statusOption }}" @selected(request('status') === $statusOption)>{{ ucfirst($statusOption) }}</option>
                        @endforeach
                    </select>
                    <select name="sort" class="form-select form-select-sm" style="max-width: 175px;"
                        onchange="this.form.submit()" aria-label="Urutkan transaksi">
                        <option value="newest" @selected(request('sort', 'newest') === 'newest')>Hari terbaru dulu</option>
                        <option value="oldest" @selected(request('sort') === 'oldest')>Hari terlama dulu</option>
                        <option value="amount" @selected(request('sort') === 'amount')>Nominal terbesar</option>
                    </select>
                    @if(request()->hasAny(['q', 'status', 'approval', 'tanggal_awal', 'tanggal_akhir']) || request('sort', 'newest') !== 'newest')
                        <a href="{{ route('admin.transactions') }}" class="btn btn-sm btn-outline-secondary">Reset</a>
                    @endif
                </form>
            </div>
        </div>

        <div class="card-body">
            @if($currentDay)
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="fw-semibold">
                        <i class="bi bi-calendar3"></i>
                        {{ \Illuminate\Support\Carbon::parse($currentDay)->isoFormat('dddd, D MMMM Y') }}
                    </div>
                    <small class="text-body-secondary">
                        {{ count($transactions) }} transaksi pada hari ini
                    </small>
                </div>
            @endif

            <div class="table-responsive">
                <table id="txTable" class="table table-striped table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>User</th>
                            <th>Harga</th>
                            <th>Berlaku</th>
                            <th>Status</th>
                            <th>Approval</th>
                            <th>Metode</th>
                            <th>Order ID</th>
                            <th>Dibuat</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($transactions as $index => $tx)
                            @php
                                $txUser = $tx->user;
                                $approval = $tx->latestApproval;
                                $needsCheck = (bool) ($approval && $approval->isPending());
                                $neverReviewed = $tx->approvals->isEmpty();
                                $statusColors = ['success' => 'success', 'pending' => 'warning', 'failed' => 'danger', 'expired' => 'secondary'];
                                $approvalColors = ['pending' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];
                                $historyJson = $tx->approvals->map(fn ($a) => [
                                    'status' => $a->status,
                                    'label' => $a->statusLabel(),
                                    'note' => $a->note,
                                    'admin' => $a->actor(),
                                    'decided_at' => $a->decided_at?->format('d M Y H:i'),
                                    'created_at' => $a->created_at?->format('d M Y H:i'),
                                ])->values()->toJson();
                            @endphp
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>
                                    <span class="fw-semibold">{{ $txUser?->username ?? '-' }}</span>
                                    <br><small class="text-body-secondary">{{ $txUser?->email ?? '-' }}</small>
                                    @if($txUser?->isVip())
                                        <br><small class="text-warning">VIP s/d {{ $txUser->vip_until->format('d M Y H:i') }}</small>
                                    @endif
                                </td>
                                <td class="text-nowrap">Rp {{ number_format((float) $tx->amount, 0, ',', '.') }}</td>
                                <td><span class="badge text-bg-secondary">{{ $tx->duration_days }} hari</span></td>
                                <td>
                                    <span class="badge text-bg-{{ $statusColors[$tx->status] ?? 'secondary' }}">{{ $tx->status }}</span>
                                    @if($needsCheck)
                                        <br><span class="badge text-bg-warning mt-1"><i class="bi bi-search"></i> perlu verifikasi</span>
                                    @endif
                                </td>
                                <td>
                                    @if($approval)
                                        <span class="badge text-bg-{{ $approvalColors[$approval->status] ?? 'secondary' }}">{{ $approval->statusLabel() }}</span>
                                    @else
                                        <span class="badge text-bg-light border text-body-secondary">—</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">{{ $tx->payment_method ?: '-' }}</td>
                                <td><code class="small">{{ $tx->midtrans_order_id ?: '-' }}</code></td>
                                <td class="text-nowrap">
                                    <small>{{ $tx->created_at?->format('d M Y H:i') }}</small>
                                    @if($tx->paid_at)
                                        <br><small class="text-success">dibayar {{ $tx->paid_at->format('d M Y H:i') }}</small>
                                    @endif
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-info js-detail"
                                        data-user="{{ ($txUser?->name ?: '-') . ' (' . ($txUser?->username ?? '-') . ')' }}"
                                        data-email="{{ $txUser?->email ?? '-' }}"
                                        data-order="{{ $tx->midtrans_order_id ?: '-' }}"
                                        data-amount="{{ (float) $tx->amount }}"
                                        data-days="{{ $tx->duration_days }}"
                                        data-status="{{ $tx->status }}"
                                        data-approval="{{ $approval?->status }}"
                                        data-approval-label="{{ $approval?->statusLabel() }}"
                                        data-method="{{ $tx->payment_method ?: '-' }}"
                                        data-created="{{ $tx->created_at?->format('d M Y H:i') ?: '-' }}"
                                        data-paid="{{ $tx->paid_at?->format('d M Y H:i') ?: '-' }}"
                                        data-expires="{{ $tx->expires_at?->format('d M Y H:i') ?: '-' }}"
                                        data-vip="{{ $txUser?->isVip() ? $txUser->vip_until->format('d M Y H:i') : '-' }}"
                                        data-decider="{{ $approval && $approval->source === 'admin' ? $approval->actor() : '-' }}"
                                        data-note="{{ $approval?->note ?: '-' }}"
                                        data-history="{{ $historyJson }}">
                                        <i class="bi bi-eye"></i> Detail
                                    </button>

                                    @if($needsCheck)
                                        <form method="POST" action="{{ route('admin.payments.approve', $tx->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success"
                                                data-confirm
                                                data-title="Setujui pembayaran ini?"
                                                data-text="Sistem akan memverifikasi ke Midtrans lebih dulu. VIP user diaktifkan sesuai durasi transaksi."
                                                data-submit="Ya, Setujui">
                                                <i class="bi bi-check2-circle"></i> Approve
                                            </button>
                                        </form>
                                        <button type="button" class="btn btn-sm btn-warning js-reject"
                                            data-id="{{ $tx->id }}"
                                            data-order="{{ $tx->midtrans_order_id }}">
                                            <i class="bi bi-x-circle"></i> Reject
                                        </button>
                                    @elseif($neverReviewed && $tx->status !== \App\Models\Transaction::STATUS_SUCCESS)
                                        <form method="POST" action="{{ route('admin.payments.review', $tx->id) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-warning"
                                                data-confirm
                                                data-title="Masukkan ke antrean verifikasi?"
                                                data-text="Transaksi ini akan ditandai perlu diperiksa, lalu bisa di-approve atau di-reject."
                                                data-submit="Ya, Periksa">
                                                <i class="bi bi-search"></i> Periksa
                                            </button>
                                        </form>
                                    @endif

                                    <form method="POST" action="{{ route('admin.transactions.destroy', $tx->id) }}" class="d-inline">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"
                                            data-confirm
                                            data-title="Hapus transaksi ini?"
                                            data-text="Transaksi {{ $tx->midtrans_order_id }} akan dihapus permanen."
                                            data-submit="Ya, Hapus">
                                            <i class="bi bi-trash"></i> Hapus
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center text-body-secondary py-3">
                                    {{ request()->hasAny(['q', 'status', 'approval', 'tanggal_awal', 'tanggal_akhir']) ? 'Transaksi tidak ditemukan.' : 'Belum ada transaksi.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if($transactions->total() > 0)
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                    <small class="text-body-secondary">
                        Hari ke-{{ $transactions->currentPage() }} dari {{ $transactions->lastPage() }}
                        &middot; {{ count($transactions) }} transaksi
                        @if($currentDay)
                            &middot; {{ \Illuminate\Support\Carbon::parse($currentDay)->format('d M Y') }}
                        @endif
                    </small>
                    {{ $transactions->links('pagination::bootstrap-5') }}
                </div>
            @endif
        </div>
    </div>

    {{-- ============ NOTIFIKASI TELEGRAM USER & STATUS VIP (paling bawah halaman) ============ --}}
    <div class="card shadow-sm">
        <div class="card-header py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h3 class="card-title h6 mb-0"><i class="bi bi-telegram"></i> Notifikasi Telegram User &amp; Status VIP</h3>
            <input type="search" id="tgSearch" class="form-control form-control-sm" style="max-width: 260px;"
                placeholder="Cari username / email / chat id">
        </div>
        <div class="card-body">
            <p class="small text-body-secondary mb-3">
                Tombol <b>Cabut</b> menghapus masa aktif VIP user secara langsung (transaksi tetap tersimpan).
            </p>

            <div class="table-responsive" style="max-height: 340px; overflow: auto;">
                <table class="table table-sm table-striped align-middle mb-0" id="tgTable">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Chat ID</th>
                            <th>Status</th>
                            <th>VIP</th>
                            <th style="width: 300px;">Atur Chat ID</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($users as $tgUser)
                            <tr data-search="{{ strtolower($tgUser->username.' '.$tgUser->email.' '.($tgUser->telegram_chat_id ?? '')) }}">
                                <td class="fw-semibold">{{ $tgUser->username }}</td>
                                <td class="small">{{ $tgUser->email }}</td>
                                <td><code class="small">{{ $tgUser->telegram_chat_id ?: '—' }}</code></td>
                                <td>
                                    @if($tgUser->telegramLinked())
                                        <span class="badge text-bg-success"><i class="bi bi-check-circle"></i> Terhubung</span>
                                    @elseif($tgUser->telegram_chat_id)
                                        <span class="badge text-bg-warning">Belum diverifikasi</span>
                                    @else
                                        <span class="badge text-bg-secondary">Belum diisi</span>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    @if($tgUser->isVip())
                                        <span class="badge text-bg-primary" title="Masa aktif VIP">
                                            <i class="bi bi-crown"></i> s/d {{ $tgUser->vip_until->format('d M Y') }}
                                        </span>
                                        <form method="POST" action="{{ route('admin.users.revokeVip', $tgUser->id) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                                data-confirm
                                                data-title="Cabut VIP {{ $tgUser->username }}?"
                                                data-text="Masa aktif VIP user ini akan dihapus sehingga ia langsung non-VIP. Transaksi tetap tersimpan sebagai riwayat."
                                                data-submit="Ya, Cabut VIP">
                                                <i class="bi bi-person-x"></i> Cabut
                                            </button>
                                        </form>
                                    @elseif($tgUser->vip_until)
                                        <span class="badge text-bg-secondary" title="VIP sudah berakhir">
                                            habis {{ $tgUser->vip_until->format('d M Y') }}
                                        </span>
                                    @else
                                        <span class="badge text-bg-light text-body-secondary">Bukan VIP</span>
                                    @endif
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('admin.users.telegram', $tgUser->id) }}" class="d-flex gap-1">
                                        @csrf
                                        <input type="text" name="telegram_chat_id" class="form-control form-control-sm"
                                            value="{{ $tgUser->telegram_chat_id }}" placeholder="123456789"
                                            pattern="-?[0-9]{1,30}" title="Chat ID berupa angka">
                                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                                            <i class="bi bi-save"></i> Simpan
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-body-secondary py-3">Belum ada user terdaftar.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

</div>

{{-- ============ MODAL TAMBAH TRANSAKSI MANUAL ============ --}}
<div class="modal fade" id="addTxModal" tabindex="-1" aria-labelledby="addTxLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('admin.transactions.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h2 class="modal-title h5" id="addTxLabel"><i class="bi bi-crown"></i> Tambah VIP (Pembayaran Manual)</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body">
                <p class="small text-body-secondary mb-3">
                    Untuk pembayaran di luar Midtrans (tunai / transfer manual). Status
                    <b>success</b> langsung menambah masa aktif VIP user.
                </p>

                <div class="mb-2">
                    <label class="form-label" for="tx_user">User</label>
                    <select name="users_id" id="tx_user" class="form-select @error('users_id') is-invalid @enderror" required>
                        <option value="">— pilih user —</option>
                        @foreach($users as $userOption)
                            <option value="{{ $userOption->id }}" @selected((string) old('users_id') === (string) $userOption->id)>
                                {{ $userOption->username }} ({{ $userOption->email }})
                            </option>
                        @endforeach
                    </select>
                    @error('users_id')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label" for="tx_amount">Harga (Rp)</label>
                        <input type="number" name="amount" id="tx_amount" class="form-control @error('amount') is-invalid @enderror"
                            value="{{ old('amount') }}" min="1" placeholder="30000" required>
                        @error('amount')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="tx_days">Berlaku (hari)</label>
                        <input type="number" name="duration_days" id="tx_days" class="form-control @error('duration_days') is-invalid @enderror"
                            value="{{ old('duration_days', 30) }}" min="1" max="3650" required>
                        @error('duration_days')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="row g-2 mt-0">
                    <div class="col-6">
                        <label class="form-label" for="tx_status">Status</label>
                        <select name="status" id="tx_status" class="form-select @error('status') is-invalid @enderror" required>
                            @foreach(['success', 'pending', 'failed', 'expired'] as $statusOption)
                                <option value="{{ $statusOption }}" @selected(old('status', 'success') === $statusOption)>
                                    {{ ucfirst($statusOption) }}
                                </option>
                            @endforeach
                        </select>
                        @error('status')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="col-6">
                        <label class="form-label" for="tx_method">Metode</label>
                        <input type="text" name="payment_method" id="tx_method" class="form-control @error('payment_method') is-invalid @enderror"
                            value="{{ old('payment_method', 'Manual') }}" maxlength="50" placeholder="Tunai / Transfer">
                        @error('payment_method')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save"></i> Simpan Transaksi</button>
            </div>
        </form>
    </div>
</div>

{{-- ============ MODAL TOLAK PEMBAYARAN (wajib alasan) ============ --}}
<div class="modal fade" id="rejectTxModal" tabindex="-1" aria-labelledby="rejectTxLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="rejectTxForm" action="" class="modal-content">
            @csrf
            <div class="modal-header">
                <h2 class="modal-title h5" id="rejectTxLabel"><i class="bi bi-x-circle"></i> Tolak Pembayaran</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p class="small mb-2">Order: <code id="rejectTxOrder">-</code></p>
                <div class="alert alert-warning py-2 small">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Pastikan kamu sudah memverifikasi transaksi dari sumber yang valid
                    (dashboard Midtrans / mutasi bank) sebelum menolak.
                    User akan menerima notifikasi beserta alasan penolakan.
                </div>
                <label class="form-label" for="rejectTxNote">Alasan penolakan <span class="text-danger">*</span></label>
                <textarea name="note" id="rejectTxNote" class="form-control" rows="3"
                    minlength="3" maxlength="500" required
                    placeholder="Contoh: tidak ditemukan pembayaran dengan nominal tersebut pada mutasi bank."></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning btn-sm"><i class="bi bi-x-octagon"></i> Tolak Pembayaran</button>
            </div>
        </form>
    </div>
</div>

{{-- ============ MODAL DETAIL PEMBAYARAN ============ --}}
<div class="modal fade" id="detailTxModal" tabindex="-1" aria-labelledby="detailTxLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="detailTxLabel"><i class="bi bi-receipt"></i> Detail Pembayaran</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <div class="small text-body-secondary">User</div>
                        <div id="dtUser" class="fw-semibold">-</div>
                        <div id="dtEmail" class="small text-body-secondary">-</div>
                    </div>
                    <div class="col-md-6">
                        <div class="small text-body-secondary">Order ID</div>
                        <code id="dtOrder">-</code>
                    </div>

                    <div class="col-md-3">
                        <div class="small text-body-secondary">Nominal</div>
                        <div id="dtAmount" class="fw-semibold">-</div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-body-secondary">Durasi</div>
                        <div id="dtDays">-</div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-body-secondary">Status Transaksi</div>
                        <div id="dtStatus">-</div>
                    </div>
                    <div class="col-md-3">
                        <div class="small text-body-secondary">Status Approval</div>
                        <div id="dtApproval">-</div>
                    </div>

                    <div class="col-md-4">
                        <div class="small text-body-secondary">Metode Pembayaran</div>
                        <div id="dtMethod">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-body-secondary">Dibuat</div>
                        <div id="dtCreated">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-body-secondary">Dibayar</div>
                        <div id="dtPaid">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-body-secondary">Berakhir (order)</div>
                        <div id="dtExpires">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-body-secondary">VIP user s/d</div>
                        <div id="dtVip" class="text-warning">-</div>
                    </div>
                    <div class="col-md-4">
                        <div class="small text-body-secondary">Diputuskan oleh</div>
                        <div id="dtDecider">-</div>
                    </div>

                    <div class="col-12">
                        <div class="small text-body-secondary">Catatan / alasan</div>
                        <div id="dtNote" class="small">-</div>
                    </div>
                </div>

                <hr>
                <h3 class="h6 fw-semibold"><i class="bi bi-clock-history"></i> Riwayat tindakan admin</h3>
                <ul class="list-unstyled small mb-0" id="dtHistory">
                    <li class="text-body-secondary">Belum ada tindakan.</li>
                </ul>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<style>
    /* Tombol aksi di kolom terakhir dibuat ringkas supaya rapi satu baris */
    #txTable td:last-child form { display: inline; }
    #txTable td:last-child .btn {
        margin: .1rem .2rem .1rem 0;
        padding: .25rem .5rem;
        font-size: .75rem;
        line-height: 1.2;
    }
    #txTable code { word-break: break-all; }
    #txTable td .badge + .badge { margin-top: .25rem; }
</style>
<script>
    (function () {
        var statusColor = { success: 'success', pending: 'warning', failed: 'danger', expired: 'secondary' };
        var approvalColor = { pending: 'warning', approved: 'success', rejected: 'danger' };

        var rejectUrlTpl = @json(route('admin.payments.reject', ['id' => '__TXID__']));

        function esc(v) {
            return String(v == null ? '' : v)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function rp(n) {
            return 'Rp ' + Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });
        }

        // klik pada baris tabel: Detail (dari data atribut baris) & Reject
        var txTable = document.getElementById('txTable');
        if (txTable) {
            txTable.addEventListener('click', function (e) {
                var rejectBtn = e.target.closest('.js-reject');
                if (rejectBtn) {
                    document.getElementById('rejectTxForm').action = rejectUrlTpl.replace('__TXID__', rejectBtn.dataset.id || '');
                    document.getElementById('rejectTxOrder').textContent = rejectBtn.dataset.order || '-';
                    document.getElementById('rejectTxNote').value = '';
                    if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectTxModal')).show();
                    return;
                }

                var detailBtn = e.target.closest('.js-detail');
                if (detailBtn) {
                    fillDetail(detailBtn.dataset);
                    if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('detailTxModal')).show();
                }
            });
        }

        function fillDetail(d) {
            document.getElementById('dtUser').textContent = d.user || '-';
            document.getElementById('dtEmail').textContent = d.email || '-';
            document.getElementById('dtOrder').textContent = d.order || '-';
            document.getElementById('dtAmount').textContent = rp(d.amount);
            document.getElementById('dtDays').textContent = d.days ? d.days + ' hari' : '-';
            document.getElementById('dtStatus').innerHTML =
                '<span class="badge text-bg-' + (statusColor[d.status] || 'secondary') + '">' + esc(d.status || '-') + '</span>';
            document.getElementById('dtApproval').innerHTML = d.approval
                ? '<span class="badge text-bg-' + (approvalColor[d.approval] || 'secondary') + '">' + esc(d.approvalLabel || d.approval) + '</span>'
                : '<span class="badge text-bg-light border text-body-secondary">—</span>';
            document.getElementById('dtMethod').textContent = d.method || '-';
            document.getElementById('dtCreated').textContent = d.created || '-';
            document.getElementById('dtPaid').textContent = d.paid || '-';
            document.getElementById('dtExpires').textContent = d.expires || '-';
            document.getElementById('dtVip').textContent = d.vip || '-';
            document.getElementById('dtDecider').textContent = d.decider || '-';
            document.getElementById('dtNote').textContent = d.note || '-';

            var history = [];
            try { history = JSON.parse(d.history || '[]'); } catch (e) { history = []; }

            var hist = document.getElementById('dtHistory');
            hist.innerHTML = '';
            if (!history.length) {
                hist.innerHTML = '<li class="text-body-secondary">Belum ada tindakan admin.</li>';
                return;
            }
            history.forEach(function (h) {
                var li = document.createElement('li');
                li.className = 'border-start border-3 ps-2 mb-2';
                var head = '<span class="badge text-bg-' + (approvalColor[h.status] || 'secondary') + '">' + esc(h.label) + '</span> ' +
                    '<span class="text-body-secondary">' + esc(h.admin || '-') + ' &middot; ' + esc(h.decided_at || h.created_at || '-') + '</span>';
                li.innerHTML = head + (h.note ? '<div class="small">' + esc(h.note) + '</div>' : '');
                hist.appendChild(li);
            });
        }

        // pencarian pada daftar Chat ID Telegram user
        var tgSearch = document.getElementById('tgSearch');
        if (tgSearch) {
            tgSearch.addEventListener('input', function () {
                var q = this.value.toLowerCase();
                document.querySelectorAll('#tgTable tbody tr').forEach(function (tr) {
                    var hay = (tr.getAttribute('data-search') || tr.textContent || '').toLowerCase();
                    tr.style.display = hay.indexOf(q) !== -1 ? '' : 'none';
                });
            });
        }

        // kalau ada error validasi, buka lagi modal tambah transaksi
        @if($errors->any() && !$errors->has('note'))
        (function () {
            var el = document.getElementById('addTxModal');
            if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
        })();
        @endif

        // error pada alasan penolakan -> buka lagi modal reject
        @error('note')
        (function () {
            var el = document.getElementById('rejectTxModal');
            if (el && window.bootstrap) bootstrap.Modal.getOrCreateInstance(el).show();
        })();
        @enderror
    })();
</script>

@endsection
