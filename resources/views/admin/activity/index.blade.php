@extends('layouts.app')

@section('title', 'Aktivitas platform')
@section('breadcrumb', 'Aktivitas')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">JEJAK OPERASIONAL</p><h1>Aktivitas platform</h1><p>Perubahan akun admin, perjalanan pesanan, pembayaran, dan pencairan terbaru.</p></div>
    <span class="date-chip">{{ $activities->count() }} aktivitas terakhir</span>
</div>

<section class="panel admin-section">
    <div class="admin-activity-list admin-activity-list-large">
        @forelse ($activities as $activity)
            <article class="admin-activity-row">
                <span class="activity-dot"></span>
                <div>
                    <strong>{{ $activity['description'] }}</strong>
                    <small>{{ $activity['type'] }} · {{ $activity['actor'] }}{{ $activity['reference'] ? ' · '.$activity['reference'] : '' }}</small>
                </div>
                <time class="activity-time" datetime="{{ $activity['occurred_at']?->toIso8601String() }}">{{ $activity['occurred_at']?->format('d M Y, H:i') }}</time>
            </article>
        @empty
            <p class="table-empty">Belum ada aktivitas yang tercatat.</p>
        @endforelse
    </div>
</section>
@endsection
