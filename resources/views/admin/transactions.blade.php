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
        <div class="col-sm-6 col-xl-3">
            <div class="info-box">
                <span class="info-box-icon bg-success"><i class="bi bi-cash-stack"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Pendapatan VIP</span>
                    <span class="info-box-number">Rp {{ number_format($stats['success_amount'], 0, ',', '.') }}</span>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="info-box">
                <span class="info-box-icon bg-primary"><i class="bi bi-check2-circle"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Berhasil</span>
                    <span class="info-box-number">{{ $stats['success_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="info-box">
                <span class="info-box-icon bg-warning"><i class="bi bi-hourglass-split"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Pending</span>
                    <span class="info-box-number">{{ $stats['pending_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="info-box">
                <span class="info-box-icon bg-orange"><i class="bi bi-search"></i></span>
                <div class="info-box-content">
                    <span class="info-box-text">Perlu Verifikasi</span>
                    <span class="info-box-number">{{ $stats['review_count'] }}</span>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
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

    {{-- ============ DATA BERLANGGANAN & TRANSAKSI (AJAX DataTables) ============ --}}
    <div class="card shadow-sm mb-4">
        <div class="card-header py-2">
            <h3 class="card-title h6 mb-0"><i class="bi bi-people"></i> Data Berlangganan &amp; Transaksi</h3>
            <div class="card-tools d-flex gap-2">
                <select id="txApprovalFilter" class="form-select form-select-sm" style="width: 190px;">
                    <option value="">Semua Approval</option>
                    <option value="pending">Menunggu Verifikasi</option>
                    <option value="approved">Disetujui</option>
                    <option value="rejected">Ditolak</option>
                    <option value="none">Tanpa Approval</option>
                </select>
                <select id="txStatusFilter" class="form-select form-select-sm" style="width: 140px;">
                    <option value="">Semua Status</option>
                    @foreach(['pending', 'success', 'failed', 'expired'] as $statusOption)
                        <option value="{{ $statusOption }}">{{ ucfirst($statusOption) }}</option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="card-body">
            <div class="table-responsive">
                <table id="txTable" class="table table-striped table-hover align-middle w-100">
                    <thead>
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>User</th>
                            <th>Tipe</th>
                            <th>Harga</th>
                            <th>Berlaku</th>
                            <th>Status</th>
                            <th>Approval</th>
                            <th>Metode</th>
                            <th>Order ID</th>
                            <th>Dibuat</th>
                            <th style="width: 240px;">Aksi</th>
                        </tr>
                    </thead>
                </table>
            </div>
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
                Chat ID diisi dan ditandai <b>terverifikasi oleh admin</b>. Notifikasi pembayaran pribadi
                (berhasil / pending / diperiksa / disetujui / ditolak) hanya dikirim ke user yang chat ID-nya
                sudah terisi &amp; terverifikasi. Kosongkan kolom untuk berhenti mengirim.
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

<link rel="stylesheet" href="https://cdn.datatables.net/1.13.7/css/jquery.dataTables.min.css">
<style>
    .dataTables_wrapper { width: 100% !important; }
    table.dataTable thead th.sorting,
    table.dataTable thead th.sorting_asc,
    table.dataTable thead th.sorting_desc {
        background-image: none !important;
    }
    #txTable td:last-child form { display: inline; }
    #txTable td:last-child .btn {
        padding: .25rem .5rem;
        font-size: .75rem;
        line-height: 1.2;
    }
</style>
<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/1.13.7/js/jquery.dataTables.min.js"></script>
<script>
    (function () {
        function esc(v) {
            return String(v == null ? '' : v)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function rp(n) {
            return 'Rp ' + Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });
        }

        var statusColor = { success: 'success', pending: 'warning', failed: 'danger', expired: 'secondary' };
        var approvalColor = { pending: 'warning', approved: 'success', rejected: 'danger' };

        var statusFilterEl = document.getElementById('txStatusFilter');
        var approvalFilterEl = document.getElementById('txApprovalFilter');

        // preset filter dari URL, mis. link dari dashboard: /admin/transactions?approval=pending
        try {
            var urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('status')) statusFilterEl.value = urlParams.get('status');
            if (urlParams.get('approval')) approvalFilterEl.value = urlParams.get('approval');
        } catch (e) {}

        var rejectUrlTpl = @json(route('admin.payments.reject', ['id' => '__TXID__']));

        var table = $('#txTable').DataTable({
            ajax: {
                url: @json(route('admin.api.transactions')),
                data: function (d) {
                    d.status = statusFilterEl.value || '';
                    d.approval = approvalFilterEl.value || '';
                }
            },
            order: [[9, 'desc']],
            columns: [
                { data: null, orderable: false, searchable: false, defaultContent: '' },
                {
                    data: 'username',
                    orderable: false,
                    render: function (data, type, row) {
                        var html = '<span class="fw-semibold">' + esc(row.username) + '</span>' +
                            '<br><small class="text-body-secondary">' + esc(row.email) + '</small>';
                        if (row.vip_until) {
                            html += '<br><small class="text-warning">VIP s/d ' + esc(row.vip_until) + '</small>';
                        }
                        if (row.needs_check) {
                            html += '<br><small class="text-warning"><i class="bi bi-search"></i> perlu verifikasi</small>';
                        }
                        return html;
                    }
                },
                { data: 'type', orderable: false, render: function (d) { return '<span class="badge text-bg-dark">' + esc(d) + '</span>'; } },
                { data: 'amount', render: function (d) { return rp(d); } },
                {
                    data: 'duration_days',
                    render: function (d) {
                        return d ? '<span class="badge text-bg-secondary">' + d + ' hari</span>' : '-';
                    }
                },
                {
                    data: 'status',
                    orderable: false,
                    render: function (d) {
                        return '<span class="badge text-bg-' + (statusColor[d] || 'secondary') + '">' + esc(d) + '</span>';
                    }
                },
                {
                    data: 'approval_status',
                    orderable: false,
                    render: function (d, type, row) {
                        if (!d) return '<span class="badge text-bg-light border text-body-secondary">—</span>';
                        return '<span class="badge text-bg-' + (approvalColor[d] || 'secondary') + '">' +
                            esc(row.approval_label || d) + '</span>';
                    }
                },
                { data: 'payment_method', orderable: false, render: function (d) { return esc(d); } },
                { data: 'midtrans_order_id', orderable: false, render: function (d) { return '<code class="small">' + esc(d) + '</code>'; } },
                {
                    data: 'created_at',
                    render: function (d, type, row) {
                        // Uruturut pakai ISO supaya benar secara kronologis —
                        // format tampilan "16 Dec 2026 10:09" justru salah urut bila
                        // di-sort sebagai teks ("9 Dec" dianggap lebih besar).
                        if (type === 'sort' || type === 'type' || type === 'filter') {
                            return row.created_at_sort || '';
                        }

                        var html = '<small>' + esc(d || '-') + '</small>';
                        if (row.paid_at) {
                            html += '<br><small class="text-success">dibayar ' + esc(row.paid_at) + '</small>';
                        }
                        return html;
                    }
                },
                { data: 'action', orderable: false, searchable: false }
            ],
            pageLength: 10,
            lengthMenu: [5, 10, 25, 50, 100],
            drawCallback: function () {
                var start = this.api().page.info().start;
                $('#txTable tbody tr').each(function (i) {
                    $('td:eq(0)', this).text(start + i + 1);
                });
            },
            language: {
                search: "Cari:",
                lengthMenu: "Tampilkan _MENU_ data",
                info: "Menampilkan _START_ - _END_ dari _TOTAL_ transaksi",
                processing: "Memuat...",
                emptyTable: "Belum ada transaksi.",
                zeroRecords: "Transaksi tidak ditemukan.",
                paginate: {
                    first: "Pertama", last: "Terakhir",
                    next: "Berikutnya", previous: "Sebelumnya"
                }
            }
        });

        // filter status & status approval via AJAX
        statusFilterEl.addEventListener('change', function () {
            table.ajax.reload();
        });
        approvalFilterEl.addEventListener('change', function () {
            table.ajax.reload();
        });

        // tombol Reject -> modal wajib alasan
        $('#txTable tbody').on('click', '.js-reject', function () {
            var id = this.dataset.id || '';
            document.getElementById('rejectTxForm').action = rejectUrlTpl.replace('__TXID__', id);
            document.getElementById('rejectTxOrder').textContent = this.dataset.order || '-';
            document.getElementById('rejectTxNote').value = '';
            if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectTxModal')).show();
        });

        // tombol Detail -> isi modal dari baris DataTables
        $('#txTable tbody').on('click', '.js-detail', function () {
            var row = table.row($(this).closest('tr')).data();
            if (!row) return;
            fillDetail(row);
            if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('detailTxModal')).show();
        });

        function fillDetail(r) {
            document.getElementById('dtUser').textContent = (r.user_name || '-') + ' (' + (r.username || '-') + ')';
            document.getElementById('dtEmail').textContent = r.email || '-';
            document.getElementById('dtOrder').textContent = r.midtrans_order_id || '-';
            document.getElementById('dtAmount').textContent = rp(r.amount);
            document.getElementById('dtDays').textContent = r.duration_days ? r.duration_days + ' hari' : '-';
            document.getElementById('dtStatus').innerHTML =
                '<span class="badge text-bg-' + (statusColor[r.status] || 'secondary') + '">' + esc(r.status) + '</span>';
            document.getElementById('dtApproval').innerHTML = r.approval_status
                ? '<span class="badge text-bg-' + (approvalColor[r.approval_status] || 'secondary') + '">' + esc(r.approval_label) + '</span>'
                : '<span class="badge text-bg-light border text-body-secondary">—</span>';
            document.getElementById('dtMethod').textContent = r.payment_method || '-';
            document.getElementById('dtCreated').textContent = r.created_at || '-';
            document.getElementById('dtPaid').textContent = r.paid_at || '-';
            document.getElementById('dtExpires').textContent = r.expires_at || '-';
            document.getElementById('dtVip').textContent = r.vip_until || '-';
            document.getElementById('dtDecider').textContent = r.approval_admin || '-';
            document.getElementById('dtNote').textContent = r.approval_note || '-';

            var hist = document.getElementById('dtHistory');
            hist.innerHTML = '';
            if (!r.history || !r.history.length) {
                hist.innerHTML = '<li class="text-body-secondary">Belum ada tindakan admin.</li>';
                return;
            }
            r.history.forEach(function (h) {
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
