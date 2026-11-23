@extends('layouts.admin')

@section('title', 'Tambah pengguna')

@section('admin')
    <div class="flex max-w-lg flex-col gap-5">
        <h1 class="text-2xl font-bold">Tambah pengguna</h1>

        <form method="POST" action="{{ route('admin.users.store') }}" class="flex flex-col gap-4 rounded-xl border border-stone-200 bg-white p-5 text-sm">
            @csrf
            <label class="flex flex-col gap-1"><span class="font-medium">Nama</span>
                <input type="text" name="name" value="{{ old('name') }}" required maxlength="100" class="rounded-lg border border-stone-300 px-3 py-2"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">Email</span>
                <input type="email" name="email" value="{{ old('email') }}" required class="rounded-lg border border-stone-300 px-3 py-2"></label>
            <label class="flex flex-col gap-1"><span class="font-medium">Peran</span>
                <select name="role" class="rounded-lg border border-stone-300 px-3 py-2">
                    @foreach ($roles as $role)
                        <option value="{{ $role->value }}" @selected(old('role', 'USER') === $role->value)>{{ $role->label() }}</option>
                    @endforeach
                </select></label>
            <x-password-input />
            <p class="-mt-2 text-xs text-stone-500">Pengguna dapat menggantinya sendiri di halaman Akun.</p>
            <label class="flex flex-col gap-1"><span class="font-medium">Ulangi kata sandi</span>
                <input type="password" name="password_confirmation" required autocomplete="new-password" class="rounded-lg border border-stone-300 px-3 py-2"></label>

            <div class="flex gap-3">
                <button class="rounded-lg bg-stone-900 px-4 py-2 font-semibold text-white hover:bg-stone-700">Buat akun</button>
                <a href="{{ route('admin.users.index') }}" class="rounded-lg px-4 py-2 hover:bg-stone-100">Batal</a>
            </div>
        </form>
    </div>
@endsection
