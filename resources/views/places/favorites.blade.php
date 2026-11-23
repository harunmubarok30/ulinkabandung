@extends('layouts.app')

@section('title', 'Favorit saya')

@section('content')
    <div class="flex flex-col gap-5">
        <div>
            <h1 class="text-2xl font-bold">Favorit saya</h1>
            <p class="mt-1 text-sm text-ink-muted">Tempat yang Anda simpan, terbaru di atas.</p>
        </div>

        @if ($places->isEmpty())
            <p class="rounded-2xl border border-dashed border-line/70 bg-white p-8 text-center text-sm text-ink-muted">
                Belum ada favorit. Buka halaman tempat lalu tekan &ldquo;Simpan favorit&rdquo;.
                <a href="{{ route('search') }}" class="text-brand underline">Jelajah tempat</a>
            </p>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($places as $place)
                    <x-place-card :place="$place" />
                @endforeach
            </div>
            {{ $places->links() }}
        @endif
    </div>
@endsection
