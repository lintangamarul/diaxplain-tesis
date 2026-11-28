@extends('layouts.guest')

@section('title', 'Masuk ke Akun DiaXplain')

@section('content')
<div class="max-w-md mx-auto my-6 sm:my-10">
    <div class="bg-white rounded-2xl border border-slate-200/90 shadow-sm p-6 sm:p-8 space-y-6">
        <div class="space-y-1.5">
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-md text-xs font-semibold bg-teal-50 text-teal-800 border border-teal-200/80">
                Autentikasi Terproteksi
            </span>
            <h1 class="text-2xl font-extrabold text-slate-900">Masuk ke DiaXplain</h1>
            <p class="text-xs sm:text-sm text-slate-600">Masukkan email dan kata sandi akun terdaftar Anda untuk mengakses workspace SPK.</p>
        </div>

        <form action="{{ route('login.post') }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label for="email" class="block text-sm font-semibold text-slate-800 mb-1">Alamat Email</label>
                <span id="email-hint" class="block text-xs text-slate-500 mb-1.5">Gunakan alamat email akun Anda yang terdaftar.</span>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="{{ old('email') }}"
                    required
                    autocomplete="username"
                    autocorrect="off"
                    autocapitalize="off"
                    spellcheck="false"
                    aria-describedby="email-hint"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-slate-900 focus:border-teal-600"
                >
                <p class="field-error-msg hidden text-xs text-rose-600 mt-1 items-center gap-1">
                    <span aria-hidden="true">⚠</span> Masukkan format alamat email yang valid.
                </p>
            </div>

            <div>
                <label for="password" class="block text-sm font-semibold text-slate-800 mb-1">Kata Sandi</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 text-slate-900 focus:border-teal-600"
                >
            </div>

            <div class="flex items-center justify-between text-xs">
                <label for="remember" class="inline-flex items-center gap-2 text-slate-700 cursor-pointer py-1">
                    <input type="checkbox" id="remember" name="remember" class="w-4 h-4 rounded accent-teal-700">
                    <span>Ingat sesi saya</span>
                </label>
                <a href="{{ route('register') }}" class="font-semibold text-teal-700 hover:underline">Belum punya akun? Daftar</a>
            </div>

            <button type="submit" enterkeyhint="done" class="w-full py-3 px-4 rounded-xl bg-teal-700 hover:bg-teal-800 text-white font-bold text-sm shadow-xs transition tap-target">
                Masuk Sekarang
            </button>
        </form>

        <div class="pt-4 border-t border-slate-200/80 text-xs text-slate-500 leading-relaxed">
            Akses <strong>Tenaga Medis</strong> dan <strong>Administrator</strong> dikelola melalui verifikasi akun dan kontrol peran (RBAC). Hubungi administrator apabila memerlukan aktivasi peran klinis.
        </div>
    </div>
</div>
@endsection
