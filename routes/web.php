<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\WatchItemController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\MyAlbumController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\VipPackageController;
use App\Http\Controllers\Admin\PaymentApprovalController;

// Collection
Route::get('/', [WatchItemController::class, 'index'])->name('collection');
Route::get('/watchitem/{id}', [WatchItemController::class, 'detail'])->name('watchitem.detail');
Route::post('/watchitem/{id}/review', [WatchItemController::class, 'storeReview'])->name('watchitem.review');

// Payment (Midtrans)
Route::get('/vip', [PaymentController::class, 'vipPage'])->name('vip');
Route::post('/checkout', [PaymentController::class, 'checkout'])->middleware('auth')->name('checkout');
Route::get('/payment/status/{orderId}', [PaymentController::class, 'status'])->middleware('auth')->name('payment.status');
Route::post('/payment/report', [PaymentController::class, 'report'])->middleware('auth')->name('payment.report');
Route::post('/payment/callback', [PaymentController::class, 'callback'])->name('payment.callback');
Route::get('/payment/done', [PaymentController::class, 'done'])->name('payment.done');

// Auth User
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'register']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// User
Route::get('/statistics', [WatchItemController::class, 'statistics'])->name('statistics')->middleware('auth');
Route::post('/watchitem/{id}/favorite', [WatchItemController::class, 'toggleFavorite'])->name('watchitem.favorite');
Route::get('/favorites', [WatchItemController::class, 'favorites'])->name('favorites')->middleware('auth');
Route::delete('/favorites/{id}', [WatchItemController::class, 'destroyFavorite'])->name('favorites.destroy')->middleware('auth');
Route::delete('/watchitem/{id}/progress', [WatchItemController::class, 'destroyProgress'])->name('watchitem.progress.destroy')->middleware('auth');

// Notifikasi website user (database notification) — hanya notifikasi miliknya sendiri
Route::get('/notifications/{id}/read', [NotificationController::class, 'read'])
    ->whereUuid('id')->middleware('auth')->name('notifications.read');
Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])
    ->middleware('auth')->name('notifications.readAll');

// My Album (album tontonan pribadi - fitur VIP).
// Halaman bisa dibuka guest (state terkunci); semua aksi tulis wajib login + VIP (dicek lagi di backend).
Route::get('/my-album', [MyAlbumController::class, 'index'])->name('myalbum.index');
Route::post('/my-album/from-collection/{id}', [MyAlbumController::class, 'storeFromCollection'])
    ->whereNumber('id')->middleware('auth')->name('myalbum.store-from-collection');
Route::get('/my-album/create', [MyAlbumController::class, 'create'])
    ->middleware('auth')->name('myalbum.create');
Route::post('/my-album', [MyAlbumController::class, 'store'])
    ->middleware('auth')->name('myalbum.store');
Route::get('/my-album/{id}', [MyAlbumController::class, 'show'])
    ->whereNumber('id')->middleware('auth')->name('myalbum.show');
Route::get('/my-album/{id}/edit', [MyAlbumController::class, 'edit'])
    ->whereNumber('id')->middleware('auth')->name('myalbum.edit');
Route::put('/my-album/{id}', [MyAlbumController::class, 'update'])
    ->whereNumber('id')->middleware('auth')->name('myalbum.update');
Route::delete('/my-album/{id}', [MyAlbumController::class, 'destroy'])
    ->whereNumber('id')->middleware('auth')->name('myalbum.destroy');

// Auth Admin
Route::get('/admin/login', [AuthController::class, 'showAdminLogin'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'adminLogin']);
Route::post('/admin/logout', [AuthController::class, 'adminLogout'])->name('admin.logout');

// Admin Panel (protected by admin middleware)
Route::prefix('admin')->name('admin.')->middleware('admin')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/manage', [AdminController::class, 'manage'])->name('manage');
    Route::delete('/manage/bulk', [AdminController::class, 'destroyBulk'])->name('manage.bulkDestroy');
    Route::get('/api/items', [AdminController::class, 'apiIndex'])->name('api.items');
    Route::delete('/review/{id}', [AdminController::class, 'destroyReview'])->name('review.destroy');
    Route::get('/add', [AdminController::class, 'add'])->name('add');
    Route::post('/add', [AdminController::class, 'store'])->name('store');
    Route::get('/edit/{id}', [AdminController::class, 'edit'])->name('edit');
    Route::put('/edit/{id}', [AdminController::class, 'update'])->name('update');
    Route::delete('/delete/{id}', [AdminController::class, 'destroy'])->name('destroy');

    // Transaksi & pengaturan VIP (pengaturan digabung ke halaman ini)
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions');
    Route::post('/transactions', [TransactionController::class, 'store'])->name('transactions.store');
    Route::get('/api/transactions', [TransactionController::class, 'apiIndex'])->name('api.transactions');
    Route::delete('/transactions/{id}', [TransactionController::class, 'destroy'])->name('transactions.destroy');

    // Kelola paket VIP (harga + durasi)
    Route::post('/vip-packages', [VipPackageController::class, 'store'])->name('packages.store');
    Route::delete('/vip-packages/{id}', [VipPackageController::class, 'destroy'])->name('packages.destroy');

    // Verifikasi & persetujuan pembayaran VIP (hanya admin terautentikasi)
    Route::post('/payments/{id}/approve', [PaymentApprovalController::class, 'approve'])
        ->whereNumber('id')->name('payments.approve');
    Route::post('/payments/{id}/reject', [PaymentApprovalController::class, 'reject'])
        ->whereNumber('id')->name('payments.reject');
    Route::post('/payments/{id}/review', [PaymentApprovalController::class, 'requestReview'])
        ->whereNumber('id')->name('payments.review');
    Route::post('/users/{id}/telegram', [PaymentApprovalController::class, 'updateTelegram'])
        ->whereNumber('id')->name('users.telegram');
    // Cabut VIP user (vip_until -> null) tanpa menghapus transaksinya
    Route::delete('/users/{id}/vip', [TransactionController::class, 'revokeVip'])
        ->whereNumber('id')->name('users.revokeVip');

    // Notifikasi website admin (database notification)
    Route::get('/notifications/{id}/read', [NotificationController::class, 'adminRead'])
        ->whereUuid('id')->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'adminReadAll'])
        ->name('notifications.readAll');
});

Route::get('/_tg-debug', fn () => [
    'review' => config('services.telegram.thread_review'),
    'error' => config('services.telegram.thread_error'),
    'payment' => config('services.telegram.thread_payment'),
    'issue' => config('services.telegram.thread_issue'),
    'token_set' => (bool) config('services.telegram.token'),
]);