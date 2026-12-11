<x-guest-layout>
<div class="min-h-screen min-h-[100svh] bg-slate-950 flex flex-col items-center px-4 py-6 md:py-12">

    <div class="w-full max-w-[440px] my-auto">
        <form method="POST" action="{{ route('login.verify.cancel') }}">
            @csrf
            <button type="submit" class="inline-flex items-center gap-2 text-sm font-semibold text-slate-400 hover:text-white transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
                Batal, kembali ke halaman login
            </button>
        </form>

        <div class="mt-4 rounded-3xl bg-slate-900 border border-slate-800 overflow-hidden">
            <div class="app-sidebar-bg px-6 py-5 text-on-accent flex items-center gap-3">
                <span class="flex-none w-10 h-10 rounded-xl bg-white flex items-center justify-center p-1">
                    <img src="{{ asset('images/logo-jersic.png') }}" alt="JERSIC.ID" class="w-full h-full object-contain" width="40" height="40">
                </span>
                <div class="min-w-0">
                    <p class="font-extrabold text-[15px] tracking-wide">Verifikasi login</p>
                    <p class="text-[11.5px] font-semibold" style="color:#9CD3F0">Pastikan yang masuk memang pemilik akun</p>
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

                <p class="text-sm text-slate-400">Password benar. Ketik kode 6 digit yang dikirim ke <strong class="text-slate-200">{{ $maskedEmail }}</strong>. Kode berlaku {{ $minutes }} menit dan hanya bisa dipakai sekali.</p>

                <form method="POST" action="{{ route('login.verify') }}" class="mt-5 space-y-4">
                    @csrf
                    <label for="otp_code" class="block text-xs font-semibold text-slate-300">Kode verifikasi dari email</label>
                    <input id="otp_code" type="text" name="code" required autofocus autocomplete="one-time-code" inputmode="numeric" pattern="[0-9 ]*" maxlength="7"
                        placeholder="••••••"
                        class="w-full h-[60px] rounded-2xl bg-slate-950 border border-slate-700 text-center text-[28px] font-bold tracking-[0.45em] text-white placeholder-slate-600 focus:border-cyan-500 focus:ring-4 focus:ring-cyan-500/10">

                    <button type="submit"
                        class="w-full h-[52px] rounded-2xl text-on-accent font-bold text-[15px] hover:brightness-110 active:scale-[0.99] transition"
                        style="background: linear-gradient(90deg, #0B3B66 0%, #0B5A85 55%, #0E7490 100%)">
                        Verifikasi dan masuk
                    </button>
                </form>

                <form method="POST" action="{{ route('login.verify.resend') }}" class="mt-4 text-[13px]">
                    @csrf
                    <span class="text-slate-400">Kode tidak masuk?</span>
                    <button type="submit" class="font-semibold text-cyan-400 hover:text-cyan-300">Kirim ulang kode</button>
                </form>

                <p class="mt-6 pt-4 border-t border-slate-800 text-xs text-slate-500">
                    Cek juga folder Spam/Promosi. Bila email tidak juga masuk, minta Owner memeriksa email Anda di Kelola User, atau masuk dengan Google/sidik jari.
                </p>
            </div>
        </div>
    </div>
</div>
</x-guest-layout>
