@extends('layouts.admin')

@section('title', 'Dashboard admin')

@section('admin')
    <div class="flex flex-col gap-6">
        <h1 class="text-2xl font-bold">Dashboard admin</h1>

        <section aria-labelledby="pending" class="flex flex-col gap-3">
            <h2 id="pending" class="text-lg font-semibold">Menunggu tindakan</h2>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ($pending as $item)
                    <a href="{{ $item['url'] }}" class="rounded-xl border border-stone-200 bg-white p-4 hover:border-amber-300">
                        <p class="text-3xl font-bold {{ $item['total'] > 0 ? 'text-amber-600' : 'text-stone-300' }}">{{ $item['total'] }}</p>
                        <p class="mt-1 text-sm text-stone-600">{{ $item['label'] }}</p>
                        @if ($item['own'] > 0)
                            <p class="mt-1 text-xs text-amber-700">+ {{ $item['own'] }} milik Anda, menunggu peninjau lain</p>
                        @endif
                    </a>
                @endforeach
            </div>
            @if (collect($pending)->sum('own') > 0)
                <p class="rounded-xl border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" role="status">
                    Item milik Anda sendiri tidak dapat Anda putuskan selama ada Admin lain. Minta Admin lain meninjaunya.
                </p>
            @endif
        </section>

        <div class="grid gap-4 md:grid-cols-3">
            <section class="rounded-xl border border-stone-200 bg-white p-4">
                <h2 class="font-semibold">Tempat</h2>
                <dl class="mt-2 grid gap-1 text-sm">
                    @foreach ($placeCounts as $status => $total)
                        <div class="flex justify-between"><dt class="text-stone-500">{{ $status }}</dt><dd class="font-semibold">{{ number_format($total, 0, ',', '.') }}</dd></div>
                    @endforeach
                </dl>
            </section>
            <section class="rounded-xl border border-stone-200 bg-white p-4">
                <h2 class="font-semibold">Pengguna aktif</h2>
                <dl class="mt-2 grid gap-1 text-sm">
                    @foreach ($userCounts as $role => $total)
                        <div class="flex justify-between"><dt class="text-stone-500">{{ \App\Enums\UserRole::from($role)->label() }}</dt><dd class="font-semibold">{{ number_format($total, 0, ',', '.') }}</dd></div>
                    @endforeach
                </dl>
            </section>
            <section class="rounded-xl border border-stone-200 bg-white p-4">
                <h2 class="font-semibold">Review</h2>
                <p class="mt-2 text-3xl font-bold">{{ number_format($reviewCount, 0, ',', '.') }}</p>
                <p class="text-sm text-stone-500">seluruh status</p>
            </section>
        </div>

        <section class="rounded-xl border border-stone-200 bg-white p-4">
            <div class="flex items-center justify-between">
                <h2 class="font-semibold">Aktivitas terbaru</h2>
                <a href="{{ route('admin.audit.index') }}" class="inline-block text-sm text-amber-700 underline pointer-coarse:py-3">Semua log</a>
            </div>
            <ul class="mt-3 divide-y divide-stone-100 text-sm">
                @forelse ($recentLogs as $log)
                    <li class="flex flex-wrap justify-between gap-2 py-2">
                        <span><span class="font-mono text-xs">{{ $log->action }}</span> &middot; {{ $log->subject_type }} #{{ $log->subject_id }}</span>
                        <span class="text-stone-500">{{ $log->actor?->name ?? 'Sistem' }} &middot; {{ \Illuminate\Support\Carbon::parse($log->created_at)->translatedFormat('d M H.i') }}</span>
                    </li>
                @empty
                    <li class="py-4 text-center text-stone-500">Belum ada aktivitas.</li>
                @endforelse
            </ul>
        </section>
    </div>
@endsection
