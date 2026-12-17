{{-- Satu baris notifikasi pada dropdown bel (halaman user & admin).

     Belum dibaca : tebal, titik biru, garis biru di sisi kiri.
     Sudah dibaca : redup (text-body-secondary).

     Pakai: @include('partials.notification-item', ['notification' => $n, 'readRoute' => 'notifications.read']) --}}
@php
    $unread = $notification->read_at === null;
@endphp
<li>
    <a class="dropdown-item py-2 @if($unread) fw-semibold border-start border-3 border-primary rounded-0 @else text-body-secondary @endif"
        href="{{ route($readRoute, $notification->id) }}">
        <span class="d-flex justify-content-between gap-2 align-items-start">
            <span class="d-inline-flex align-items-center gap-1">
                @if($unread)
                    <span class="badge rounded-circle bg-primary p-0 flex-shrink-0" style="width: 7px; height: 7px;">&nbsp;</span>
                @endif
                <span>{{ $notification->data['title'] ?? 'Notifikasi' }}</span>
            </span>
            <small class="text-body-secondary text-nowrap">{{ $notification->created_at->diffForHumans() }}</small>
        </span>
        <small class="d-block fw-normal">
            {{ \Illuminate\Support\Str::limit((string) ($notification->data['body'] ?? ''), 90) }}
        </small>
    </a>
</li>
