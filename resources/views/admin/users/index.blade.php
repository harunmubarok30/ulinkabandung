@extends('layouts.admin')

@section('title', 'Kelola pengguna')

@section('admin')
    <div class="flex flex-col gap-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">Kelola pengguna</h1>
                <p class="mt-1 text-sm text-stone-500">Atur peran, tambah akun, atau hapus akun. Minimal satu ADMIN harus selalu ada.</p>
            </div>
            <a href="{{ route('admin.users.create') }}" class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white hover:bg-stone-700">+ Tambah pengguna</a>
        </div>

        <form method="GET" action="{{ route('admin.users.index') }}" class="flex gap-2">
            <input type="search" name="q" value="{{ $term }}" placeholder="Cari nama atau email…"
                class="grow rounded-lg border border-stone-300 px-3 py-2 text-sm">
            <button class="rounded-lg bg-stone-900 px-4 py-2 text-sm font-semibold text-white">Cari</button>
        </form>

        <div class="overflow-x-auto rounded-xl border border-stone-200 bg-white">
            <table class="w-full text-left text-sm">
                <thead class="bg-stone-50 text-xs uppercase text-stone-500">
                    <tr>
                        <th class="px-4 py-3">Pengguna</th>
                        <th class="hidden px-4 py-3 sm:table-cell">Terakhir login</th>
                        <th class="px-4 py-3">Peran</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-stone-100">
                    @forelse ($users as $u)
                        <tr>
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ $u->name }}</p>
                                <p class="text-xs text-stone-500">{{ $u->email }} &middot; {{ $u->google_sub ? 'Google' : '' }}{{ $u->google_sub && $u->hasPassword() ? ' + ' : '' }}{{ $u->hasPassword() ? 'Kata sandi' : '' }}</p>
                            </td>
                            <td class="hidden px-4 py-3 text-stone-500 sm:table-cell">
                                {{ $u->last_login_at?->translatedFormat('d M Y H.i') ?? 'belum pernah' }}
                            </td>
                            <td class="px-4 py-3">
                                @if ($u->is(auth()->user()))
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-700">{{ $u->role->label() }} (Anda)</span>
                                @else
                                    <form method="POST" action="{{ route('admin.users.role', $u) }}" class="flex flex-col gap-2 sm:flex-row">
                                        @csrf
                                        <select name="role" class="w-full rounded-lg border border-stone-300 px-2 py-1 text-sm sm:w-auto" aria-label="Peran {{ $u->name }}">
                                            @foreach ($roles as $role)
                                                <option value="{{ $role->value }}" @selected($u->role === $role)>{{ $role->label() }}</option>
                                            @endforeach
                                        </select>
                                        <button class="rounded-lg border border-stone-300 px-3 py-1 text-sm hover:bg-stone-50">Simpan</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.users.destroy', $u) }}" class="mt-1" onsubmit="return confirm('Hapus akun {{ e($u->name) }}? Identitasnya dianonimkan dan tidak dapat dibatalkan.')">
                                        @csrf @method('DELETE')
                                        <button class="text-xs text-red-700 underline">Hapus akun</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-8 text-center text-stone-500">Tidak ada pengguna yang cocok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{ $users->links() }}
    </div>
@endsection
