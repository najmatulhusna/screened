<!DOCTYPE html>
<html lang="en" data-bs-theme="light">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ trim($__env->yieldContent('title', 'SCREENED')) }}</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.13.1/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('AdminLTE-master/dist/css/adminlte.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/custom.css') }}?v={{ filemtime(public_path('css/custom.css')) }}">
</head>

@php $hasSidebar = auth()->check() || session()->has('admin_id'); @endphp
<body class="{{ $hasSidebar ? 'layout-fixed sidebar-expand-lg' : '' }} bg-body-tertiary">
    <div class="app-wrapper">

        <nav class="app-header navbar navbar-expand bg-body">
            <div class="container-fluid">
                <ul class="navbar-nav">
                    @if($hasSidebar)
                        <li class="nav-item">
                            <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button" aria-label="Toggle sidebar">
                                <i class="bi bi-list"></i>
                            </a>
                        </li>
                    @endif
                    <li class="nav-item d-none d-md-block">
                        <a href="{{ route('admin.dashboard') }}" class="nav-link">
                            <i class="bi bi-film me-1"></i> SCREENED
                        </a>
                    </li>
                </ul>

                <ul class="navbar-nav ms-auto">
                    @if(session()->has('admin_id'))
                        @php
                            $adminBellModel = \App\Models\Admin::find(session('admin_id'));
                            $adminBellUnreadItems = $adminBellModel
                                ? $adminBellModel->notifications()->whereNull('read_at')->latest()->take(8)->get()
                                : collect();
                            $adminBellReadItems = $adminBellModel
                                ? $adminBellModel->notifications()->whereNotNull('read_at')->latest()->take(6)->get()
                                : collect();
                            $adminBellUnread = $adminBellModel
                                ? (int) $adminBellModel->notifications()->whereNull('read_at')->count()
                                : 0;
                        @endphp
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown"
                                aria-expanded="false" title="Notifikasi admin" style="position: relative;">
                                <i class="bi bi-bell"></i>
                                @if($adminBellUnread)
                                    <span class="badge rounded-pill bg-danger position-absolute top-0 start-100 translate-middle"
                                        style="font-size: .6rem;">{{ $adminBellUnread > 99 ? '99+' : $adminBellUnread }}</span>
                                @endif
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end shadow"
                                style="min-width: 340px; max-height: 420px; overflow-y: auto;">
                                <li class="d-flex justify-content-between align-items-center">
                                    <h6 class="dropdown-header mb-0">Notifikasi Pembayaran</h6>
                                    @if($adminBellUnread)
                                        <span class="badge text-bg-danger rounded-pill me-2" style="font-size: .65rem;">
                                            {{ $adminBellUnread }} belum dibaca
                                        </span>
                                    @endif
                                </li>

                                @if($adminBellUnreadItems->isEmpty() && $adminBellReadItems->isEmpty())
                                    <li><span class="dropdown-item-text text-body-secondary">Belum ada notifikasi.</span></li>
                                @endif

                                @if($adminBellUnreadItems->isNotEmpty())
                                    <li><h6 class="dropdown-header text-primary">Belum dibaca</h6></li>
                                    @foreach($adminBellUnreadItems as $notification)
                                        @include('partials.notification-item', [
                                            'notification' => $notification,
                                            'readRoute' => 'admin.notifications.read',
                                        ])
                                    @endforeach
                                @endif

                                @if($adminBellReadItems->isNotEmpty())
                                    <li><h6 class="dropdown-header">Sudah dibaca</h6></li>
                                    @foreach($adminBellReadItems as $notification)
                                        @include('partials.notification-item', [
                                            'notification' => $notification,
                                            'readRoute' => 'admin.notifications.read',
                                        ])
                                    @endforeach
                                @endif

                                @if($adminBellUnread)
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <form method="POST" action="{{ route('admin.notifications.readAll') }}">
                                            @csrf
                                            <button type="submit" class="dropdown-item text-center">
                                                Tandai semua sudah dibaca
                                            </button>
                                        </form>
                                    </li>
                                @endif
                            </ul>
                        </li>
                        <li class="nav-item"><span class="nav-link">Admin</span></li>
                        <li class="nav-item">
                            <form method="POST" action="{{ route('admin.logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-link nav-link"
                                    data-confirm
                                    data-title="Logout dari SCREENED?"
                                    data-text="Sesi admin kamu akan berakhir dan harus login lagi."
                                    data-submit="Ya, Logout">Logout</button>
                            </form>
                        </li>
                    @elseif(auth()->check())
                        <li class="nav-item"><span class="nav-link">{{ auth()->user()->username }}</span></li>
                        <li class="nav-item">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-link nav-link"
                                    data-confirm
                                    data-title="Logout dari SCREENED?"
                                    data-text="Kamu akan keluar dan harus login lagi untuk menyimpan progres."
                                    data-submit="Ya, Logout">Logout</button>
                            </form>
                        </li>
                    @else
                        <li class="nav-item">
                            <a href="{{ route('login') }}" class="nav-link">Login</a>
                        </li>
                    @endif
                </ul>
            </div>
        </nav>

        @if($hasSidebar)
        <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
            <div class="sidebar-brand">
                <a href="{{ route('admin.dashboard') }}" class="brand-link">
                    <span class="brand-text fw-light">SCREENED</span>
                </a>
            </div>

            <div class="sidebar-wrapper">
                <nav class="mt-2" aria-label="Main navigation">
                    <ul class="nav sidebar-menu flex-column">
                        <li class="nav-item">
                            <a href="{{ route('collection') }}" class="nav-link">
                                <i class="nav-icon bi bi-film"></i>
                                <p>Collection</p>
                            </a>
                        </li>

                        @if(session()->has('admin_id'))
                            <li class="nav-header">ADMIN</li>
                            <li class="nav-item">
                                <a href="{{ route('admin.dashboard') }}" class="nav-link">
                                    <i class="nav-icon bi bi-speedometer2"></i>
                                    <p>Dashboard</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.manage') }}" class="nav-link">
                                    <i class="nav-icon bi bi-table"></i>
                                    <p>Manage</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.add') }}" class="nav-link">
                                    <i class="nav-icon bi bi-plus-circle"></i>
                                    <p>Add New</p>
                                </a>
                            </li>
                            <li class="nav-item">
                                <a href="{{ route('admin.transactions') }}" class="nav-link">
                                    <i class="nav-icon bi bi-receipt"></i>
                                    <p>Transaction</p>
                                </a>
                            </li>
                        @else
                            @auth
                                <li class="nav-item">
                                    <a href="{{ route('favorites') }}" class="nav-link">
                                        <i class="nav-icon bi bi-star"></i>
                                        <p>Favorites</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('statistics') }}" class="nav-link">
                                        <i class="nav-icon bi bi-bar-chart"></i>
                                        <p>Statistics</p>
                                    </a>
                                </li>
                            @endauth
                        @endif
                    </ul>
                </nav>
            </div>
        </aside>
        @endif

        <main class="app-main">
            <div class="app-content">
                <div class="container-fluid">

                    @if(session('success'))
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="bi bi-check-circle-fill"></i> {{ session('success') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @if(session('error'))
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="bi bi-exclamation-triangle-fill"></i> {{ session('error') }}
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    @endif

                    @yield('content')

                </div>
            </div>
        </main>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/@popperjs/core@2.11.8/dist/umd/popper.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.min.js"></script>
    <script src="{{ asset('AdminLTE-master/dist/js/adminlte.min.js') }}"></script>

    @include('partials.confirm-modal')

    @stack('scripts')
</body>
</html>