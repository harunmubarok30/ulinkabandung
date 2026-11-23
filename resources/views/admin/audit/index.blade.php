@extends('layouts.admin')

@section('title', 'Audit log')

@section('admin')
    <div class="flex flex-col gap-5">
        <div>
            <h1 class="font-heading text-2xl font-extrabold">Audit log &amp; rekam jejak sistem</h1>
            <p class="mt-1 text-sm text-ink-muted">Jejak perubahan penting. Hanya dibaca; catatan tidak dapat diubah dari aplikasi. Catatan disimpan {{ config("ulinkabandung.audit_retention_days") }} hari (sekitar 3 bulan), lalu dihapus otomatis setiap hari.</p>
        </div>

        <form method="GET" action="{{ route('admin.audit.index') }}" class="flex flex-wrap items-end gap-3 rounded-2xl border border-line/40 bg-white p-4 text-sm">
            <label class="flex flex-col gap-1"><span class="font-medium">Aksi</span>
                <select name="action" class="rounded-xl border border-line/70 px-3 py-2"><option value="">Semua</option>
                    @foreach ($actions as $a)<option value="{{ $a }}" @selected($filters['action'] === $a)>{{ $a }}</option>@endforeach
                </select></label>
            <label class="flex flex-col gap-1"><span class="font-medium">Objek</span>
                <select name="subject" class="rounded-xl border border-line/70 px-3 py-2"><option value="">Semua</option>
                    @foreach ($subjects as $s)<option value="{{ $s }}" @selected($filters['subject'] === $s)>{{ $s }}</option>@endforeach
                </select></label>
            <button class="rounded-full bg-brand px-4 py-2 font-semibold text-white">Saring</button>
        </form>

        <div class="overflow-x-auto rounded-2xl border border-line/40 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-surface text-xs uppercase text-ink-muted">
                    <tr><th class="px-4 py-3">Waktu</th><th class="px-4 py-3">Pelaku</th><th class="px-4 py-3">Aksi</th><th class="px-4 py-3">Objek</th><th class="px-4 py-3">Rincian</th></tr>
                </thead>
                <tbody class="divide-y divide-line/30">
                    @forelse ($logs as $log)
                        <tr class="align-top">
                            <td class="whitespace-nowrap px-4 py-3 text-ink-muted">{{ \Illuminate\Support\Carbon::parse($log->created_at)->translatedFormat('d M Y H.i') }}</td>
                            <td class="px-4 py-3">{{ $log->actor?->name ?? 'Sistem' }}</td>
                            <td class="px-4 py-3 font-mono text-xs">{{ $log->action }}</td>
                            <td class="px-4 py-3">{{ $log->subject_type }} #{{ $log->subject_id }}</td>
                            <td class="max-w-xs break-words px-4 py-3 font-mono text-xs text-ink-soft">{{ json_encode($log->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-ink-muted">Tidak ada catatan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $logs->links() }}
    </div>
@endsection
