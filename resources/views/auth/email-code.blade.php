<x-guest-layout>
<div class="min-h-screen min-h-[100svh] bg-slate-950 flex flex-col items-center px-4 py-6 md:py-12">

    <div class="w-full max-w-[440px] my-auto">
        <a href="{{ route('login') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-400 hover:text-white transition-colors">
            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
            Kembali ke halaman login
        </a>

        <div class="mt-4 rounded-3xl bg-slate-900 border border-slate-800 overflow-hidden">
            <div class="app-sidebar-bg px-6 py-5 text-on-accent flex items-center gap-3">
                <span class="flex-none w-10 h-10 rounded-xl bg-white flex items-center justify-center p-1">
                    <img src="{{ asset('images/logo-jersic.png') }}" alt="JERSIC.ID" class="w-full h-full object-contain" width="40" height="40">
                </span>
                <div class="min-w-0">
                    <p class="font-extrabold text-[15px] tracking-wide">Masuk dengan kode email</p>
                    <p class="text-[11.5px] font-semibold" style="color:#9CD3F0">Untuk HP baru, passkey hilang, atau lupa password</p>
                </div>
            </div>

            <div class="px-6 py-6">
                @if (session('success'))
                    <div class="mb-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-sm text-emerald-400">{{ session('success') }}</div>
                @endif

                @if ($errors->any())
                    <div class="mb-4 p-3 rounded-xl bg-red-500/10 border border-red-500/30" role="alert">
                        <ul class="text-sm text-red-400 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($step === 'email')
                    {{-- Langkah 1: isi email --}}
                    <p class="text-sm text-slate-400">Isi email akun WMS Anda. Kami kirim <strong class="text-slate-200">kode 6 digit</strong> yang berlaku {{ \App\Services\EmailLoginCode::TTL_MINUTES }} menit.</p>

                    <form method="POST" action="{{ route('login.email-code.send') }}" class="mt-5 space-y-4">
                        @csrf
                        <label class="login-field cursor-text">
                            <svg class="w-5 h-5 flex-shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="M3 7l9 6 9-6" /></svg>
                            <span class="flex-1 min-w-0">
                                <span class="block text-xs font-semibold text-slate-300 mb-0.5">Email</span>
                                <input type="email" name="email" value="{{ $email }}" required autofocus autocomplete="username" inputmode="email" placeholder="nama@jersic.id">
                            </span>
                        </label>

                        <label class="flex items-center gap-2 text-[13px] text-slate-400 cursor-pointer">
                            <input type="checkbox" name="remember" value="1" @checked($remember) class="w-[18px] h-[18px] rounded-md border-slate-600 bg-slate-950 text-cyan-600 focus:ring-cyan-500/30">
                            Tetap masuk 30 hari di perangkat ini
                        </label>

                        <button type="submit"
                            class="w-full h-[52px] rounded-2xl text-on-accent font-bold text-[15px] hover:brightness-110 active:scale-[0.99] transition"
                            style="background: linear-gradient(90deg, #0B3B66 0%, #0B5A85 55%, #0E7490 100%)">
                            Kirim kode
                        </button>
                    </form>
                @else
                    {{-- Langkah 2: ketik kode --}}
                    <p class="text-sm text-slate-400">Ketik kode 6 digit yang dikirim ke <strong class="text-slate-200">{{ $maskedEmail }}</strong>. Kode berlaku {{ $minutes }} menit dan hanya bisa dipakai sekali.</p>

                    <form method="POST" action="{{ route('login.email-code.verify') }}" class="mt-5 space-y-4">
                        @csrf
                        <label for="otp_code" class="block text-xs font-semibold text-slate-300">Kode dari email</label>
                        <input id="otp_code" type="text" name="code" required autofocus autocomplete="one-time-code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7"
                            placeholder="••••••"
                            class="w-full h-[60px] rounded-2xl bg-slate-950 border border-slate-700 text-center text-[28px] font-bold tracking-[0.45em] text-white placeholder-slate-600 focus:border-cyan-500 focus:ring-4 focus:ring-cyan-500/10">

                        <label class="flex items-center gap-2 text-[13px] text-slate-400 cursor-pointer">
                            <input type="checkbox" name="remember" value="1" @checked($remember) class="w-[18px] h-[18px] rounded-md border-slate-600 bg-slate-950 text-cyan-600 focus:ring-cyan-500/30">
                            Tetap masuk 30 hari di perangkat ini
                        </label>

                        <button type="submit"
                            class="w-full h-[52px] rounded-2xl text-on-accent font-bold text-[15px] hover:brightness-110 active:scale-[0.99] transition"
                            style="background: linear-gradient(90deg, #0B3B66 0%, #0B5A85 55%, #0E7490 100%)">
                            Masuk
                        </button>
                    </form>

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 text-[13px]">
                        <form method="POST" action="{{ route('login.email-code.send') }}">
                            @csrf
                            <input type="hidden" name="email" value="{{ $email }}">
                            <input type="hidden" name="remember" value="{{ $remember ? 1 : 0 }}">
                            <button type="submit" class="font-semibold text-cyan-400 hover:text-cyan-300">Kirim ulang kode</button>
                        </form>
                        <a href="{{ route('login.email-code', ['email' => '']) }}" class="text-slate-400 hover:text-white">Ganti email</a>
                    </div>
                @endif

                <p class="mt-6 pt-4 border-t border-slate-800 text-xs text-slate-500">
                    Email tidak masuk? Cek folder Spam/Promosi. Bila tetap tidak ada, minta Owner memeriksa email Anda di Kelola User.
                </p>
            </div>
        </div>
    </div>
</div>
</x-guest-layout>
