<!DOCTYPE html>
<html lang="id" data-bs-theme="dark">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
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
                            data-submit="Ya, Logout" title="Logout" aria-label="Logout">
                            <i class="bi bi-box-arrow-right d-md-none" aria-hidden="true"></i><span class="d-none d-md-inline">Logout</span>
                        </button>
                    </form>
                @elseif(auth()->check())
                    @php
                        $bellItems = auth()->user()->notifications()->latest()->take(8)->get();
                        $bellUnread = (int) auth()->user()->notifications()->whereNull('read_at')->count();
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
                            <li><h6 class="dropdown-header px-4">Notifikasi</h6></li>
                            @forelse($bellItems as $notification)
                                <li>
                                    <a class="dropdown-item px-4 {{ $notification->read_at ? '' : 'fw-semibold' }}"
                                        href="{{ route('notifications.read', $notification->id) }}">
                                        <span class="d-flex justify-content-between gap-2">
                                            <span>{{ $notification->data['title'] ?? 'Notifikasi' }}</span>
                                            <small class="text-body-secondary text-nowrap">{{ $notification->created_at->diffForHumans() }}</small>
                                        </span>
                                        <small class="d-block text-body-secondary">
                                            {{ \Illuminate\Support\Str::limit((string) ($notification->data['body'] ?? ''), 90) }}
                                        </small>
                                    </a>
                                </li>
                            @empty
                                <li><span class="dropdown-item-text text-body-secondary">Belum ada notifikasi.</span></li>
                            @endforelse
                            @if($bellUnread)
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <form method="POST" action="{{ route('notifications.readAll') }}">
                                        @csrf
                                        <button type="submit" class="dropdown-item text-center px-4">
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
                            data-submit="Ya, Logout" title="Logout" aria-label="Logout">
                            <i class="bi bi-box-arrow-right d-md-none" aria-hidden="true"></i><span class="d-none d-md-inline">Logout</span>
                        </button>
                    </form>
                @else
                    <a href="{{ route('login') }}">Login</a>
                @endif
            </div>

        </div>
    </header>

    {{-- Navigasi bawah khusus HP (<= 767px): menggantikan menu hamburger --}}
    <nav class="mobile-bottom-nav" aria-label="Navigasi utama">
        @if(session()->has('admin_id'))
            {{-- admin yang sedang melihat halaman publik: menu admin tetap di bawah --}}
            <a href="{{ route('collection') }}" class="{{ request()->routeIs('collection', 'watchitem.*') ? 'active' : '' }}">
                <i class="bi bi-film" aria-hidden="true"></i><span>Collection</span>
            </a>
            <a href="{{ route('admin.dashboard') }}">
                <i class="bi bi-speedometer2" aria-hidden="true"></i><span>Dashboard</span>
            </a>
            <a href="{{ route('admin.manage') }}">
                <i class="bi bi-table" aria-hidden="true"></i><span>Manage</span>
            </a>
            <a href="{{ route('admin.add') }}">
                <i class="bi bi-plus-circle" aria-hidden="true"></i><span>Add New</span>
            </a>
            <a href="{{ route('admin.transactions') }}">
                <i class="bi bi-receipt" aria-hidden="true"></i><span>Transaction</span>
            </a>
        @else
            <a href="{{ route('collection') }}" class="{{ request()->routeIs('collection', 'watchitem.*') ? 'active' : '' }}"
                @if(request()->routeIs('collection')) aria-current="page" @endif>
                <i class="bi bi-film" aria-hidden="true"></i><span>Collection</span>
            </a>
            <a href="{{ route('vip') }}" class="{{ request()->routeIs('vip') ? 'active' : '' }}"
                @if(request()->routeIs('vip')) aria-current="page" @endif>
                <i class="bi bi-gem" aria-hidden="true"></i><span>VIP</span>
            </a>
            @auth
                <a href="{{ route('favorites') }}" class="{{ request()->routeIs('favorites') ? 'active' : '' }}"
                    @if(request()->routeIs('favorites')) aria-current="page" @endif>
                    <i class="bi bi-heart" aria-hidden="true"></i><span>Favorites</span>
                </a>
                <a href="{{ route('statistics') }}" class="{{ request()->routeIs('statistics') ? 'active' : '' }}"
                    @if(request()->routeIs('statistics')) aria-current="page" @endif>
                    <i class="bi bi-bar-chart" aria-hidden="true"></i><span>Statistics</span>
                </a>
            @endauth
            <a href="{{ route('myalbum.index') }}" class="{{ request()->routeIs('myalbum.*') ? 'active' : '' }}"
                @if(request()->routeIs('myalbum.*')) aria-current="page" @endif>
                <i class="bi bi-collection-play" aria-hidden="true"></i><span>My Album</span>
            </a>
            @guest
                <a href="{{ route('login') }}" class="{{ request()->routeIs('login', 'register') ? 'active' : '' }}">
                    <i class="bi bi-person-circle" aria-hidden="true"></i><span>Login</span>
                </a>
            @endguest
        @endif
    </nav>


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


    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.min.js"></script>
    <script src="{{ asset('AdminLTE-master/dist/js/adminlte.min.js') }}"></script>

    @stack('scripts')
</body>
</html>
