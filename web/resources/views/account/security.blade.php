@extends('layouts.app')

@section('title', 'Keamanan Akun & Ubah Kata Sandi')
@section('page_title', 'Keamanan Akun')

@section('content')
<div class="max-w-3xl space-y-6">
    <!-- Header -->
    <div>
        <h1 class="text-2xl font-extrabold text-slate-900">Profil &amp; Keamanan Akun</h1>
        <p class="text-xs sm:text-sm text-slate-600 mt-0.5">Kelola informasi profil Anda dan perbarui kata sandi secara berkala untuk menjaga keamanan data kesehatan.</p>
    </div>

    <!-- Account Info & Update Display Name -->
    <section aria-labelledby="profile-heading" class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200/80">
            <div>
                <h2 id="profile-heading" class="text-base font-bold text-slate-900">Informasi Profil</h2>
                <p class="text-xs text-slate-500">Email dan peran akun ditetapkan oleh sistem untuk integritas hak akses (RBAC).</p>
            </div>
            <span class="inline-flex items-center px-2.5 py-1 rounded-md text-xs font-semibold border {{ $user->roleBadgeClasses() }}">
                {{ $user->roleBadgeLabel() }}
            </span>
        </div>

        <form action="{{ route('account.profile.update') }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="profile_name" class="block text-xs font-bold text-slate-700 mb-1">Nama Tampilan</label>
                    <input
                        type="text"
                        id="profile_name"
                        name="name"
                        value="{{ old('name', $user->displayName()) }}"
                        required
                        maxlength="100"
                        autocomplete="name"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600"
                    >
                </div>
                <div>
                    <label for="profile_email" class="block text-xs font-bold text-slate-700 mb-1">Alamat Email Terdaftar</label>
                    <input
                        type="email"
                        id="profile_email"
                        value="{{ $user->email }}"
                        disabled
                        class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2 text-sm font-mono text-slate-500 cursor-not-allowed"
                    >
                </div>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="px-5 py-2.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs sm:text-sm font-semibold shadow-xs transition tap-target">
                    Simpan Nama Profil
                </button>
            </div>
        </form>
    </section>

    <!-- Change Password Form -->
    <section aria-labelledby="password-heading" class="bg-white rounded-2xl border border-slate-200/90 p-6 shadow-2xs space-y-5">
        <div class="pb-4 border-b border-slate-200/80">
            <h2 id="password-heading" class="text-base font-bold text-slate-900">Ubah Kata Sandi</h2>
            <p class="text-xs text-slate-500 mt-0.5">Gunakan kata sandi kuat (minimal 8 karakter, kombinasi huruf besar, huruf kecil, angka, dan simbol).</p>
        </div>

        <form action="{{ route('account.password.update') }}" method="POST" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="current_password" class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Saat Ini</label>
                <input
                    type="password"
                    id="current_password"
                    name="current_password"
                    required
                    autocomplete="current-password"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600"
                >
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="new_password" class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Baru</label>
                    <input
                        type="password"
                        id="new_password"
                        name="password"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600"
                    >
                </div>
                <div>
                    <label for="new_password_confirmation" class="block text-xs font-bold text-slate-700 mb-1">Konfirmasi Kata Sandi Baru</label>
                    <input
                        type="password"
                        id="new_password_confirmation"
                        name="password_confirmation"
                        required
                        minlength="8"
                        autocomplete="new-password"
                        class="w-full rounded-xl border border-slate-300 px-3.5 py-2 text-sm text-slate-900 focus:border-teal-600"
                    >
                </div>
            </div>

            <div class="flex justify-end pt-2">
                <button type="submit" enterkeyhint="done" class="px-5 py-2.5 rounded-xl bg-teal-700 hover:bg-teal-800 text-white text-xs sm:text-sm font-semibold shadow-xs transition tap-target">
                    Perbarui Kata Sandi
                </button>
            </div>
        </form>
    </section>
</div>
@endsection
