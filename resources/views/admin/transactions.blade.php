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

    {{-- ============ DATA BERLANGGANAN & TRANSAKSI (kartu ala notifikasi Telegram) ============ --}}
    <div class="card shadow-sm mb-4">
        <div class="card-header py-2 d-flex flex-wrap align-items-center gap-2">
            <h3 class="card-title h6 mb-0 me-auto"><i class="bi bi-telegram"></i> Data Berlangganan &amp; Transaksi</h3>
            <input type="search" id="txSearch" class="form-control form-control-sm" style="max-width: 190px;"
                placeholder="Cari user / order ID">
            <select id="txApprovalFilter" class="form-select form-select-sm" style="max-width: 190px;">
                <option value="">Semua Approval</option>
                <option value="pending">Menunggu Verifikasi</option>
                <option value="approved">Disetujui</option>
                <option value="rejected">Ditolak</option>
                <option value="none">Tanpa Approval</option>
            </select>
            <select id="txStatusFilter" class="form-select form-select-sm" style="max-width: 150px;">
                <option value="">Semua Status</option>
                @foreach(['pending', 'success', 'failed', 'expired'] as $statusOption)
                    <option value="{{ $statusOption }}">{{ ucfirst($statusOption) }}</option>
                @endforeach
            </select>
            <select id="txSort" class="form-select form-select-sm" style="max-width: 165px;" aria-label="Urutkan transaksi">
                <option value="newest">Terbaru dulu</option>
                <option value="oldest">Terlama dulu</option>
                <option value="amount">Nominal terbesar</option>
            </select>
        </div>

        <div class="card-body">
            {{-- Daftar kartu: satu transaksi = satu bubble pesan ala Telegram --}}
            <div id="txFeed" class="tx-feed d-flex flex-column gap-3" aria-live="polite">
                <div class="text-center text-body-secondary py-4">
                    <span class="spinner-border spinner-border-sm me-2" role="status"></span>Memuat transaksi…
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3 pt-2 border-top">
                <small class="text-body-secondary" id="txInfo">Memuat data…</small>
                <nav class="d-flex align-items-center gap-1" id="txPager" aria-label="Halaman transaksi"></nav>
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

<style>
    /* ====================================================================
     |  Kartu transaksi ala notifikasi Telegram
     * ================================================================= */
    .tx-feed .tx-msg {
        display: flex;
        gap: .75rem;
        align-items: flex-start;
    }

    .tx-feed .tx-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: grid;
        place-items: center;
        flex-shrink: 0;
        font-weight: 600;
        font-size: .95rem;
        color: #fff;
        box-shadow: 0 1px 2px rgba(0, 0, 0, .15);
    }

    .tx-feed .tx-bubble {
        flex: 1 1 auto;
        min-width: 0;
        background: var(--bs-body-bg);
        border: 1px solid var(--bs-border-color);
        border-radius: 4px 16px 16px 16px;
        box-shadow: 0 1px 2px rgba(0, 0, 0, .04);
        padding: .6rem .85rem .6rem;
    }

    .tx-feed .tx-head {
        display: flex;
        justify-content: space-between;
        gap: .75rem;
        align-items: baseline;
    }

    .tx-feed .tx-title {
        font-weight: 600;
        font-size: .9rem;
    }

    .tx-feed .tx-time {
        font-size: .7rem;
        color: var(--bs-secondary-color);
        white-space: nowrap;
    }

    .tx-feed .tx-check {
        color: var(--bs-success);
        font-weight: 600;
        letter-spacing: -2px;
    }

    .tx-feed .tx-lines {
        display: grid;
        grid-template-columns: 5.75rem 1fr;
        gap: .15rem .6rem;
        font-size: .82rem;
        margin-top: .35rem;
        word-break: break-word;
    }

    .tx-feed .tx-k {
        color: var(--bs-secondary-color);
    }

    .tx-feed .tx-note {
        grid-column: 1 / -1;
        font-style: italic;
        color: var(--bs-secondary-color);
    }

    .tx-feed .tx-actions {
        display: flex;
        flex-wrap: wrap;
        gap: .35rem;
        margin-top: .6rem;
        padding-top: .5rem;
        border-top: 1px dashed var(--bs-border-color);
    }

    .tx-feed .tx-actions form {
        display: inline;
    }

    .tx-feed .tx-actions .btn {
        border-radius: 8px;
        font-size: .74rem;
        padding: .25rem .65rem;
    }

    @media (max-width: 575.98px) {
        .tx-feed .tx-avatar { display: none; }
        .tx-feed .tx-lines { grid-template-columns: 5rem 1fr; }
    }
</style>
<script>
    (function () {
        var feed = document.getElementById('txFeed');
        var infoEl = document.getElementById('txInfo');
        var pagerEl = document.getElementById('txPager');
        var statusFilterEl = document.getElementById('txStatusFilter');
        var approvalFilterEl = document.getElementById('txApprovalFilter');
        var searchEl = document.getElementById('txSearch');
        var sortEl = document.getElementById('txSort');

        var statusColor = { success: 'success', pending: 'warning', failed: 'danger', expired: 'secondary' };
        var approvalColor = { pending: 'warning', approved: 'success', rejected: 'danger' };
        var avatarColors = ['bg-primary', 'bg-success', 'bg-danger', 'bg-info', 'bg-warning', 'bg-secondary', 'bg-dark'];

        var rows = [];
        var page = 1;
        var pageSize = 10;
        var requestSeq = 0;

        var rejectUrlTpl = @json(route('admin.payments.reject', ['id' => '__TXID__']));
        var apiTxUrl = @json(route('admin.api.transactions'));

        function esc(v) {
            return String(v == null ? '' : v)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;')
                .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        }

        function rp(n) {
            return 'Rp ' + Number(n || 0).toLocaleString('id-ID', { maximumFractionDigits: 0 });
        }

        // Judul bubble mengikuti pesan Telegram yang dikirim ke admin.
        function titleFor(r) {
            if (r.approval_status === 'rejected') return { emoji: '❌', text: 'Pembayaran ditolak' };
            if (r.needs_check) return { emoji: '🔎', text: 'Pembayaran perlu diperiksa' };
            if (r.approval_status === 'approved') return { emoji: '🎉', text: 'Pembayaran disetujui' };
            if (r.status === 'success') return { emoji: '🎉', text: 'Pembayaran VIP berhasil' };
            if (r.status === 'pending') return { emoji: '⏳', text: 'Pembayaran VIP baru' };
            return { emoji: '⚠️', text: 'Pembayaran gagal/kedaluwarsa' };
        }

        function cardHtml(r) {
            var head = titleFor(r);
            var name = String(r.username || r.user_name || '?').trim();
            var initial = (name.charAt(0) || '?').toUpperCase();
            var color = avatarColors[Number(r.id || 0) % avatarColors.length];

            var badges = '<span class="badge text-bg-' + (statusColor[r.status] || 'secondary') + '">' + esc(r.status) + '</span>';
            if (r.needs_check) {
                badges += ' <span class="badge text-bg-warning"><i class="bi bi-search"></i> perlu verifikasi</span>';
            }
            if (r.approval_status) {
                badges += ' <span class="badge text-bg-' + (approvalColor[r.approval_status] || 'secondary') + '">'
                    + esc(r.approval_label || r.approval_status) + '</span>';
            }

            var lines = '';
            function line(k, v) {
                if (v) lines += '<span class="tx-k">' + k + '</span><span>' + v + '</span>';
            }

            line('Pembayar:', esc((r.user_name || '-') + ' (' + (r.username || '-') + ')'));
            line('Email:', esc(r.email || '-'));
            line('Order ID:', '<code class="small">' + esc(r.midtrans_order_id || '-') + '</code>');
            line('Nominal:', '<span class="fw-semibold">' + rp(r.amount) + '</span>');
            if (r.duration_days) line('Paket:', esc(r.duration_days) + ' hari');
            lines += '<span class="tx-k">Status:</span><span>' + badges + '</span>';
            if (r.payment_method && r.payment_method !== '-') line('Metode:', esc(r.payment_method));
            if (r.vip_until) line('VIP s/d:', esc(r.vip_until));
            if (r.approval_note) {
                lines += '<span class="tx-note"><span class="tx-k">Catatan:</span> ' + esc(r.approval_note) + '</span>';
            }

            // centang ganda ala Telegram hanya untuk pembayaran yang sudah sukses
            var time = esc(r.created_at || '-')
                + (r.status === 'success' ? ' <span class="tx-check" title="sudah dibayar">✓✓</span>' : '');

            return '<article class="tx-msg" data-id="' + esc(r.id) + '">'
                + '<div class="tx-avatar ' + color + '" aria-hidden="true">' + esc(initial) + '</div>'
                + '<div class="tx-bubble">'
                + '<div class="tx-head">'
                + '<span class="tx-title">' + head.emoji + ' ' + esc(head.text) + '</span>'
                + '<span class="tx-time">' + time + '</span>'
                + '</div>'
                + '<div class="tx-lines">' + lines + '</div>'
                + (r.action ? '<div class="tx-actions">' + r.action + '</div>' : '')
                + '</div>'
                + '</article>';
        }

        function currentList() {
            var q = (searchEl.value || '').trim().toLowerCase();
            var list = rows.filter(function (r) {
                if (!q) return true;
                var hay = [r.username, r.email, r.user_name, r.midtrans_order_id].join(' ').toLowerCase();
                return hay.indexOf(q) !== -1;
            });

            // urut pakai kunci ISO supaya kronologis benar (bukan alfabetis)
            var sort = sortEl.value;
            if (sort === 'amount') {
                list.sort(function (a, b) { return Number(b.amount || 0) - Number(a.amount || 0); });
            } else if (sort === 'oldest') {
                list.sort(function (a, b) {
                    return String(a.created_at_sort || '').localeCompare(String(b.created_at_sort || ''));
                });
            } else {
                list.sort(function (a, b) {
                    return String(b.created_at_sort || '').localeCompare(String(a.created_at_sort || ''));
                });
            }

            return list;
        }

        function renderPager(totalPages) {
            if (totalPages <= 1) {
                pagerEl.innerHTML = '';
                return;
            }

            var html = '<button type="button" class="btn btn-sm btn-outline-secondary" data-page="' + (page - 1) + '"'
                + (page <= 1 ? ' disabled' : '') + ' aria-label="Halaman sebelumnya">‹</button>';

            // jendela maksimal 5 nomor halaman di sekitar halaman aktif
            var from = Math.max(1, Math.min(page - 2, totalPages - 4));
            var to = Math.min(totalPages, from + 4);
            for (var p = from; p <= to; p++) {
                html += '<button type="button" class="btn btn-sm '
                    + (p === page ? 'btn-primary' : 'btn-outline-secondary')
                    + '" data-page="' + p + '">' + p + '</button>';
            }

            html += '<button type="button" class="btn btn-sm btn-outline-secondary" data-page="' + (page + 1) + '"'
                + (page >= totalPages ? ' disabled' : '') + ' aria-label="Halaman berikutnya">›</button>';

            pagerEl.innerHTML = html;
        }

        function render() {
            var list = currentList();
            var total = list.length;
            var totalPages = Math.max(1, Math.ceil(total / pageSize));

            if (page > totalPages) page = totalPages;
            if (page < 1) page = 1;

            if (!total) {
                feed.innerHTML = '<div class="text-center text-body-secondary py-4">'
                    + '<i class="bi bi-inbox fs-3 d-block mb-1"></i>'
                    + (rows.length ? 'Transaksi tidak ditemukan.' : 'Belum ada transaksi.')
                    + '</div>';
                infoEl.textContent = 'Tidak ada transaksi';
                pagerEl.innerHTML = '';
                return;
            }

            var start = (page - 1) * pageSize;
            var slice = list.slice(start, start + pageSize);

            feed.innerHTML = slice.map(cardHtml).join('');
            infoEl.textContent = 'Menampilkan ' + (start + 1) + '–' + (start + slice.length)
                + ' dari ' + total + ' transaksi';
            renderPager(totalPages);
        }

        function load() {
            // nomor urut request: respons dari filter sebelumnya yang datang
            // belakangan tidak boleh menimpa hasil filter terbaru
            var seq = ++requestSeq;

            feed.innerHTML = '<div class="text-center text-body-secondary py-4">'
                + '<span class="spinner-border spinner-border-sm me-2" role="status"></span>Memuat transaksi…</div>';

            var params = new URLSearchParams();
            if (statusFilterEl.value) params.set('status', statusFilterEl.value);
            if (approvalFilterEl.value) params.set('approval', approvalFilterEl.value);
            var qs = params.toString();

            fetch(apiTxUrl + (qs ? '?' + qs : ''), { headers: { 'Accept': 'application/json' } })
                .then(function (res) {
                    if (!res.ok) throw new Error('HTTP ' + res.status);
                    return res.json();
                })
                .then(function (payload) {
                    if (seq !== requestSeq) return;
                    rows = payload.data || [];
                    page = 1;
                    render();
                })
                .catch(function () {
                    if (seq !== requestSeq) return;
                    feed.innerHTML = '<div class="text-center text-danger py-4">'
                        + '<i class="bi bi-exclamation-triangle-fill d-block fs-3 mb-1"></i>'
                        + 'Gagal memuat transaksi. Muat ulang halaman untuk mencoba lagi.</div>';
                    infoEl.textContent = 'Gagal memuat data';
                    pagerEl.innerHTML = '';
                });
        }

        // preset filter dari URL, mis. link dari dashboard: /admin/transactions?approval=pending
        try {
            var urlParams = new URLSearchParams(window.location.search);
            if (urlParams.get('status')) statusFilterEl.value = urlParams.get('status');
            if (urlParams.get('approval')) approvalFilterEl.value = urlParams.get('approval');
        } catch (e) {}

        // filter status/approval -> ambil ulang ke server; search & urutan -> lokal
        statusFilterEl.addEventListener('change', load);
        approvalFilterEl.addEventListener('change', load);
        searchEl.addEventListener('input', function () { page = 1; render(); });
        sortEl.addEventListener('change', function () { page = 1; render(); });

        pagerEl.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-page]');
            if (!btn || btn.disabled) return;
            page = Number(btn.dataset.page) || 1;
            render();
        });

        // tombol Reject -> modal wajib alasan
        feed.addEventListener('click', function (e) {
            var rejectBtn = e.target.closest('.js-reject');
            if (rejectBtn) {
                document.getElementById('rejectTxForm').action = rejectUrlTpl.replace('__TXID__', rejectBtn.dataset.id || '');
                document.getElementById('rejectTxOrder').textContent = rejectBtn.dataset.order || '-';
                document.getElementById('rejectTxNote').value = '';
                if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('rejectTxModal')).show();
                return;
            }

            // tombol Detail -> isi modal dari data kartu yang diklik
            var detailBtn = e.target.closest('.js-detail');
            if (detailBtn) {
                var id = Number(detailBtn.dataset.id);
                var row = rows.find(function (r) { return Number(r.id) === id; });
                if (!row) return;
                fillDetail(row);
                if (window.bootstrap) bootstrap.Modal.getOrCreateInstance(document.getElementById('detailTxModal')).show();
            }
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

        // muat daftar kartu transaksi pertama kali
        load();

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
