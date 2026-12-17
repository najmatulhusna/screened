<!DOCTYPE html>
<html lang="id" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ trim($__env->yieldContent('title', 'SCREENED')) }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=DM+Sans:wght@400;500;600&family=Manrope:wght@400;500;600;700&display=swap" rel="stylesheet">

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('AdminLTE-master/dist/css/adminlte.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}?v={{ file_exists(public_path('css/custom.css')) ? filemtime(public_path('css/custom.css')) : 1 }}">
</head>

<body class="public-page">

    <header class="public-navbar">
        <div class="public-container">

            <a href="{{ route('collection') }}" class="navbar-brand-wrap">
                <span class="navbar-brand-logo">SCREENED</span>
                @if(session()->has('admin_id'))
                    <span class="navbar-admin-tag">admin</span>
                @endif
            </a>

            <button class="nav-toggle" type="button" aria-label="Buka menu"
                aria-expanded="false" aria-controls="navLinks">
                <span></span><span></span><span></span>
            </button>

            <nav class="nav-menu" id="navLinks">
                <a href="{{ route('collection') }}"
                    class="{{ request()->routeIs('collection') ? 'active' : '' }}">Collection</a>

                <a href="{{ route('vip') }}"
                    class="{{ request()->routeIs('vip') ? 'active' : '' }}">VIP</a>

                @auth
                    <a href="{{ route('favorites') }}"
                        class="{{ request()->routeIs('favorites') ? 'active' : '' }}">Favorites</a>
                    <a href="{{ route('statistics') }}"
                        class="{{ request()->routeIs('statistics') ? 'active' : '' }}">Statistics</a>
                @endauth

                {{-- My Album juga tampil untuk tamu: halamannya menampilkan state terkunci. --}}
                <a href="{{ route('myalbum.index') }}"
                    class="{{ request()->routeIs('myalbum.*') ? 'active' : '' }}">My Album</a>
            </nav>

            <div class="nav-menu">
                @if(session()->has('admin_id'))
                    <span class="nav-user">Admin</span>
                    <form method="POST" action="{{ route('admin.logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="nav-link-btn"
                            data-confirm
                            data-title="Logout dari SCREENED?"
                            data-text="Sesi admin kamu akan berakhir dan harus login lagi."
                            data-submit="Ya, Logout">Logout</button>
                    </form>
                @elseif(auth()->check())
                    @php
                        $bellUser = auth()->user();
                        $bellUnreadItems = $bellUser->notifications()->whereNull('read_at')->latest()->take(8)->get();
                        $bellReadItems = $bellUser->notifications()->whereNotNull('read_at')->latest()->take(6)->get();
                        $bellUnread = (int) $bellUser->notifications()->whereNull('read_at')->count();
                    @endphp
                    <div class="dropdown">
                        <button type="button" class="nav-link-btn dropdown-toggle" data-bs-toggle="dropdown"
                            aria-expanded="false" title="Notifikasi" style="position: relative; padding-bottom: 8px;">
                            <i class="bi bi-bell"></i>
                            @if($bellUnread)
                                <span class="badge rounded-pill bg-danger position-absolute top-0 start-100 translate-middle"
                                    style="font-size: .6rem;">{{ $bellUnread > 99 ? '99+' : $bellUnread }}</span>
                            @endif
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow"
                            style="min-width: 330px; max-height: 420px; overflow-y: auto;">
                            <li class="d-flex justify-content-between align-items-center">
                                <h6 class="dropdown-header mb-0">Notifikasi</h6>
                                @if($bellUnread)
                                    <span class="badge text-bg-danger rounded-pill me-2" style="font-size: .65rem;">
                                        {{ $bellUnread }} belum dibaca
                                    </span>
                                @endif
                            </li>

                            @if($bellUnreadItems->isEmpty() && $bellReadItems->isEmpty())
                                <li><span class="dropdown-item-text text-body-secondary">Belum ada notifikasi.</span></li>
                            @endif

                            @if($bellUnreadItems->isNotEmpty())
                                <li><h6 class="dropdown-header text-primary">Belum dibaca</h6></li>
                                @foreach($bellUnreadItems as $notification)
                                    @include('partials.notification-item', [
                                        'notification' => $notification,
                                        'readRoute' => 'notifications.read',
                                    ])
                                @endforeach
                            @endif

                            @if($bellReadItems->isNotEmpty())
                                <li><h6 class="dropdown-header">Sudah dibaca</h6></li>
                                @foreach($bellReadItems as $notification)
                                    @include('partials.notification-item', [
                                        'notification' => $notification,
                                        'readRoute' => 'notifications.read',
                                    ])
                                @endforeach
                            @endif

                            @if($bellUnread)
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="POST" action="{{ route('notifications.readAll') }}">
                                        @csrf
                                        <button type="submit" class="dropdown-item text-center">
                                            Tandai semua sudah dibaca
                                        </button>
                                    </form>
                                </li>
                            @endif
                        </ul>
                    </div>
                    @if(auth()->user()->isVip())
                        <span class="nav-user nav-user-vip" title="Sisa masa aktif VIP: {{ auth()->user()->vipCountdownText() }}">
                            <i class="bi bi-crown-fill"></i>
                            {{ auth()->user()->username }}
                            <span class="vip-badge">VIP</span>
                            <small class="vip-countdown">{{ auth()->user()->vipCountdownText() }}</small>
                        </span>
                    @else
                        <span class="nav-user">{{ auth()->user()->username }}</span>
                    @endif
                    <form method="POST" action="{{ route('logout') }}" class="d-inline">
                        @csrf
                        <button type="submit" class="nav-link-btn"
                            data-confirm
                            data-title="Logout dari SCREENED?"
                            data-text="Kamu akan keluar dan harus login lagi untuk menyimpan progres."
                            data-submit="Ya, Logout">Logout</button>
                    </form>
                @else
                    <a href="{{ route('login') }}">Login</a>
                @endif
            </div>

        </div>
    </header>


    <main class="app-content public-content">
        <div class="public-container">

            @if(session('success'))
                <div class="alert alert-success py-2">{{ session('success') }}</div>
            @endif

            @if(session('error'))
                <div class="alert alert-danger py-2">{{ session('error') }}</div>
            @endif

            @yield('content')

        </div>
    </main>

    @include('partials.confirm-modal')

    <script>
        (function () {
            var header = document.querySelector('.public-navbar');
            var toggle = document.querySelector('.nav-toggle');
            if (!header || !toggle) return;

            function setOpen(open) {
                header.classList.toggle('nav-open', open);
                toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            }

            toggle.addEventListener('click', function () {
                setOpen(!header.classList.contains('nav-open'));
            });

            header.querySelectorAll('.nav-menu a').forEach(function (link) {
                link.addEventListener('click', function () { setOpen(false); });
            });

            window.addEventListener('resize', function () {
                if (window.innerWidth > 767.98) setOpen(false);
            });
        })();
    </script>

    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.min.js"></script>
    <script src="{{ asset('AdminLTE-master/dist/js/adminlte.min.js') }}"></script>

    @stack('scripts')
</body>
</html>
