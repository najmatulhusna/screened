@extends('layouts.public')

@section('title', 'VIP - SCREENED')

@section('content')
<div class="container py-4">

    <div class="text-center mb-4">
        <h1 class="h3 mb-2">
            <i class="bi bi-crown-fill" style="color: var(--accent);"></i> Jadi Member VIP
        </h1>
        <p class="text-body-secondary mb-0">
            Buat album menontonmu, dan dapatkan profile VIP.
        </p>

        @auth
            @if($isVip)
                <div class="mt-3">
                    <span class="badge vip-badge">
                        <i class="bi bi-crown-fill"></i> VIP aktif sampai {{ $vipUntil->translatedFormat('d F Y') }}
                    </span>
                </div>
                <p class="small mt-2 mb-0" style="color: var(--accent);">
                    <i class="bi bi-arrow-repeat"></i> Bayar lagi = masa aktifmu bertambah.
                </p>
            @endif
        @endauth
    </div>

    <div class="row g-3 justify-content-center align-items-stretch">
        @foreach($packages as $package)
            <div class="col-12 col-sm-6 col-lg-4">
                <div class="card shadow-sm h-100 text-center">
                    <div class="card-body d-flex flex-column p-4">

                        <h2 class="h5 mb-1">{{ $package->name }}</h2>

                        <div class="vip-price">
                            Rp {{ number_format((float) $package->price, 0, ',', '.') }}
                        </div>

                        <p class="text-body-secondary small mb-2">
                            / {{ $package->duration_days }} hari &middot; semua konten terbuka
                        </p>

                        @auth
                            @if($isVip)
                                <p class="small mb-3 vip-renew-note">
                                    <i class="bi bi-arrow-repeat"></i>
                                    Bertambah dari {{ $vipUntil->translatedFormat('d F Y') }}
                                    menjadi {{ $vipUntil->copy()->addDays($package->duration_days)->translatedFormat('d F Y') }}
                                </p>
                            @endif
                        @endauth

                        <ul class="list-unstyled small text-start mx-auto mb-4 vip-benefits">
                            <li class="mb-1"><i class="bi bi-check-circle-fill me-2"></i>Dapatkan profil VIP</li>
                            <li class="mb-1"><i class="bi bi-check-circle-fill me-2"></i>Buat album pribadi tanpa batas</li>
                            <li class="mb-1"><i class="bi bi-check-circle-fill me-2"></i>Simpan koleksi film &amp; serial favorit</li>
                            <li class="mb-1"><i class="bi bi-check-circle-fill me-2"></i>Pantau statistik album pribadi</li>
                            <li><i class="bi bi-check-circle-fill me-2"></i>Berlaku {{ $package->duration_days }} hari</li>
                        </ul>

                        <div class="mt-auto">
                            <div class="alert alert-danger py-2 small d-none js-vip-error" role="alert"></div>
                            <div class="alert alert-info py-2 small d-none js-vip-info" role="alert"></div>

                            @guest
                                <a href="{{ route('login') }}" class="btn btn-gold w-100">
                                    <i class="bi bi-box-arrow-in-right"></i> Login dulu untuk Bayar
                                </a>
                            @else
                                <button
                                    type="button"
                                    class="btn btn-gold w-100 js-buy"
                                    data-package="{{ $package->id }}"
                                >
                                    <i class="bi bi-wallet2"></i>
                                    {{ $isVip ? 'Bayar Perpanjangan' : 'Bayar Sekarang' }}
                                </button>
                            @endguest
                        </div>

                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <p class="text-center small text-body-secondary mt-3 mb-0">
        <i class="bi bi-shield-check"></i> Pembayaran aman via Midtrans &middot; VA, QRIS, e-wallet
    </p>

    <p class="text-center small mt-2 mb-0">
        <a href="{{ route('collection') }}" class="text-decoration-none">
            <i class="bi bi-arrow-left"></i> Kembali ke Collection
        </a>
    </p>

</div>
@endsection

@push('scripts')
    @auth
        @php($snapJs = app(\App\Services\MidtransService::class)->snapJsUrl())
        @php($clientKey = config('services.midtrans.client_key'))
        @if($clientKey)
            <script src="{{ $snapJs }}" data-client-key="{{ $clientKey }}"></script>
        @endif
    @endauth

    <script>
        (function () {
            const buttons = document.querySelectorAll('.js-buy');
            if (!buttons.length) return;

            let isProcessing = false;
            let activeCard = null;
            let pollTimer = null;
            let pollAttempts = 0;

            buttons.forEach((btn) => {
                btn.dataset.defaultHtml = btn.innerHTML;
            });

            function clearPollTimer() {
                if (pollTimer) {
                    clearTimeout(pollTimer);
                    pollTimer = null;
                }
            }

            function resetButtons() {
                isProcessing = false;
                buttons.forEach((btn) => {
                    btn.disabled = false;
                    btn.innerHTML = btn.dataset.defaultHtml;
                });
            }

            function lockButtons(selectedBtn) {
                isProcessing = true;
                buttons.forEach((btn) => {
                    btn.disabled = true;
                    if (btn === selectedBtn) {
                        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Memproses...';
                    }
                });
            }

            function clearCardAlerts(card) {
                if (!card) return;
                card.querySelectorAll('.js-vip-error, .js-vip-info').forEach((el) => {
                    el.classList.add('d-none');
                    el.textContent = '';
                });
            }

            function showAlert(card, message, isError) {
                if (!card) return;
                const target = card.querySelector(isError ? '.js-vip-error' : '.js-vip-info');
                const other = card.querySelector(isError ? '.js-vip-info' : '.js-vip-error');

                if (other) other.classList.add('d-none');
                if (target) {
                    target.textContent = message;
                    target.classList.remove('d-none');
                }
            }

            function checkOrderStatus(orderId) {
                clearPollTimer();
                pollAttempts = 0;
                showAlert(activeCard, 'Memeriksa status pembayaran...', false);

                const poll = () => {
                    fetch(`{{ url('/payment/status') }}/${encodeURIComponent(orderId)}`, {
                        headers: { 'Accept': 'application/json' }
                    })
                    .then((response) => response.json())
                    .then((data) => {
                        if (data.status === 'success') {
                            showAlert(activeCard, 'Pembayaran berhasil! VIP aktif. Memuat ulang...', false);
                            setTimeout(() => {
                                window.location.reload();
                            }, 800);
                            return;
                        }

                        if (data.status === 'failed' || data.status === 'expired') {
                            resetButtons();
                            showAlert(activeCard, 'Pembayaran gagal atau kedaluwarsa. Silakan coba lagi.', true);
                            return;
                        }

                        pollAttempts += 1;
                        if (pollAttempts < 15) {
                            pollTimer = setTimeout(poll, 2000);
                        } else {
                            resetButtons();
                            showAlert(
                                activeCard,
                                'Pembayaran belum terkonfirmasi. Jika sudah membayar, tunggu sebentar lalu muat ulang halaman.',
                                false
                            );
                        }
                    })
                    .catch(() => {
                        pollAttempts += 1;
                        if (pollAttempts < 15) {
                            pollTimer = setTimeout(poll, 3000);
                        } else {
                            resetButtons();
                        }
                    });
                };

                poll();
            }

            buttons.forEach((btn) => {
                btn.addEventListener('click', async () => {
                    if (isProcessing) return;

                    clearPollTimer();
                    activeCard = btn.closest('.card');
                    clearCardAlerts(activeCard);
                    lockButtons(btn);

                    const payload = {
                        return_url: window.location.href
                    };

                    if (btn.dataset.package) {
                        payload.package_id = btn.dataset.package;
                    }

                    try {
                        const response = await fetch('{{ route('checkout') }}', {
                            method: 'POST',
                            headers: {
                                'Accept': 'application/json',
                                'Content-Type': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify(payload)
                        });

                        const data = await response.json();

                        if (!response.ok || !data.token) {
                            throw new Error(data.message || 'Gagal memulai pembayaran.');
                        }

                        if (window.snap && typeof window.snap.pay === 'function') {
                            window.snap.pay(data.token, {
                                onSuccess: () => {
                                    checkOrderStatus(data.order_id);
                                },
                                onPending: () => {
                                    checkOrderStatus(data.order_id);
                                },
                                onClose: () => {
                                    resetButtons();
                                    checkOrderStatus(data.order_id);
                                },
                                onError: () => {
                                    resetButtons();
                                    showAlert(activeCard, 'Terjadi kesalahan saat pembayaran. Silakan coba lagi.', true);
                                }
                            });
                        } else if (data.redirect_url) {
                            window.location.href = data.redirect_url;
                        } else {
                            throw new Error('Midtrans Snap belum siap dimuat.');
                        }
                    } catch (error) {
                        resetButtons();
                        showAlert(activeCard, error.message || 'Gagal memulai pembayaran.', true);
                    }
                });
            });
        })();
    </script>
@endpush