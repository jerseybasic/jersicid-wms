<x-guest-layout>
<div class="login-page min-h-screen min-h-[100svh] bg-slate-950 flex flex-col md:items-center md:px-8 md:py-8 lg:py-10 overflow-x-hidden">

    <div class="login-card relative w-full flex-1 md:flex-none md:my-auto flex flex-col lg:flex-row md:max-w-[520px] lg:max-w-[1120px] lg:min-h-[560px] xl:min-h-[600px] md:rounded-3xl md:overflow-hidden bg-slate-900">

        <!-- Ganti tema -->
        <button type="button" x-data="themeSwitch" @click="toggle()"
            :aria-label="current === 'dark' ? 'Ganti ke tema terang' : 'Ganti ke tema gelap'"
            :title="current === 'dark' ? 'Ganti ke tema terang' : 'Ganti ke tema gelap'"
            class="absolute z-30 top-4 right-4 lg:top-5 lg:right-5 w-10 h-10 rounded-xl flex items-center justify-center border transition-colors text-on-accent bg-white/10 border-white/25 hover:bg-white/20 lg:text-slate-400 lg:bg-slate-950 lg:border-slate-700 lg:hover:bg-slate-950 lg:hover:text-white">
            <svg x-show="current === 'dark'" class="w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" /></svg>
            <svg x-show="current !== 'dark'" x-cloak class="w-[18px] h-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z" /></svg>
        </button>

        <!-- ==================== PANEL BIRU: ILUSTRASI GUDANG ==================== -->
        <section class="login-hero app-sidebar-bg relative flex-none overflow-hidden lg:w-1/2 text-on-accent">
            <div class="absolute -right-16 -top-24 w-60 h-60 rounded-full bg-white/[0.05] pointer-events-none" aria-hidden="true"></div>

            <div class="relative px-5 pt-5 md:px-8 md:pt-7 lg:pl-12 lg:pr-20 lg:pt-11">
                <div class="flex items-center gap-3 pr-12 lg:pr-0">
                    <span class="flex-none w-10 h-10 lg:w-11 lg:h-11 rounded-xl lg:rounded-2xl bg-white flex items-center justify-center p-1">
                        <img src="{{ asset('images/logo-jersic.png') }}" alt="JERSIC.ID" class="w-full h-full object-contain" width="40" height="40" fetchpriority="high">
                    </span>
                    <div class="min-w-0">
                        <p class="font-extrabold text-[15px] lg:text-[17px] tracking-wide">JERSIC.ID</p>
                        <p class="text-[10.5px] lg:text-[11.5px] font-semibold" style="color:#9CD3F0">Warehouse Management System</p>
                    </div>
                </div>
                <h1 class="mt-5 lg:mt-9 text-[22px] md:text-[26px] lg:text-[27px] xl:text-[32px] leading-tight font-extrabold">
                    <span class="block">Gudang rapi,</span>
                    <span class="block">order terkirim tepat waktu</span>
                </h1>
                <p class="hidden md:block mt-2.5 text-sm" style="color:#CFE7F7">Stok per rak, picking, packing, sampai serah kurir.</p>
            </div>

            <x-login-art part="scene" class="login-scene absolute left-0 pointer-events-none" />
            <x-login-art part="clouds-row" class="lg:hidden absolute left-0 bottom-0 w-full h-[60px] md:h-[56px]" />
        </section>

        <!-- Awan pembatas (desktop), tetap di dalam kartu -->
        <x-login-art part="clouds-vertical" class="hidden lg:block absolute z-10 pointer-events-none top-0 h-full w-[118px] left-[calc(50%-60px)]" />

        <!-- ==================== FORM ==================== -->
        <section class="relative z-20 flex-1 bg-slate-900 flex flex-col justify-start lg:justify-center px-5 pt-3 pb-6 md:px-8 md:pt-4 md:pb-8 lg:pl-20 lg:pr-12 xl:pr-16 lg:py-12">

            <div class="w-full max-w-[400px] mx-auto flex-1 md:flex-none flex flex-col">
                <p class="text-[11px] lg:text-xs font-extrabold tracking-[0.16em] text-cyan-400">LOGIN PENGGUNA</p>
                <h2 class="mt-1 lg:mt-1.5 text-[22px] lg:text-[28px] font-extrabold text-white">Masuk ke gudang</h2>
                <p class="mt-1.5 text-[13px] lg:text-sm text-slate-400">Masuk dengan sidik jari, Google, atau email dan password.</p>

                @if (session('success'))
                    <div class="mt-4 p-3 rounded-xl bg-emerald-500/10 border border-emerald-500/30 text-sm text-emerald-400">{{ session('success') }}</div>
                @endif

                @if ($errors->any())
                    <div class="mt-4 p-3 rounded-xl bg-red-500/10 border border-red-500/30" role="alert">
                        <ul class="text-sm text-red-400 space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form method="POST" action="{{ route('login') }}" class="mt-5 lg:mt-7 flex-1 md:flex-none flex flex-col" x-data="loginPage(@js(['options' => route('passkey.login.options'), 'login' => route('passkey.login'), 'remember' => $rememberedDevice ?? false]))">
                    @csrf

                    <div class="space-y-3 lg:space-y-3.5">
                        <label class="login-field cursor-text">
                            <svg class="w-5 h-5 flex-shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="M3 7l9 6 9-6" /></svg>
                            <span class="flex-1 min-w-0">
                                <span class="block text-xs font-semibold text-slate-300 mb-0.5">Email</span>
                                <input type="email" name="email" id="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="nama@jersic.id">
                            </span>
                        </label>

                        <label class="login-field cursor-text">
                            <svg class="w-5 h-5 flex-shrink-0 text-slate-400" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2" /><path stroke-linecap="round" stroke-linejoin="round" d="M8 11V7a4 4 0 018 0v4" /></svg>
                            <span class="flex-1 min-w-0">
                                <span class="block text-xs font-semibold text-slate-300 mb-0.5">Password</span>
                                <input :type="show ? 'text' : 'password'" type="password" name="password" id="login_password" required autocomplete="current-password" placeholder="Masukkan password">
                            </span>
                            <button type="button" name="eyes-btn" @click="show = !show" :aria-label="show ? 'Sembunyikan password' : 'Lihat password'"
                                class="flex-shrink-0 text-slate-400 hover:text-cyan-400 transition-colors">
                                <svg x-show="!show" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M2.5 12S6 5 12 5s9.5 7 9.5 7-3.5 7-9.5 7S2.5 12 2.5 12z" /><circle cx="12" cy="12" r="3" /></svg>
                                <svg x-show="show" x-cloak class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 3l18 18M10.6 10.6a3 3 0 004.2 4.2M9.9 5.2A9.9 9.9 0 0112 5c6 0 9.5 7 9.5 7a17 17 0 01-3.2 4.1M6.6 6.6A17 17 0 002.5 12S6 19 12 19a9.6 9.6 0 004.4-1" /></svg>
                            </button>
                        </label>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center justify-between gap-x-4 gap-y-2 text-[13px]">
                        <label class="flex items-center gap-2 text-slate-400 cursor-pointer" title="Perangkat ini diingat: tidak diminta kode verifikasi lagi. Jangan dicentang di HP atau komputer milik bersama.">
                            <input type="checkbox" name="remember" value="1" x-model="remember" class="w-[18px] h-[18px] rounded-md border-slate-600 bg-slate-950 text-cyan-600 focus:ring-cyan-500/30">
                            Ingat saya
                        </label>
                        <button type="button" @click="forgot = !forgot" class="font-semibold text-cyan-400 hover:text-cyan-300">Lupa password?</button>
                    </div>
                    <p x-show="forgot" x-cloak x-transition.opacity class="mt-2 text-xs text-slate-400">Masuk dengan sidik jari atau Google, atau hubungi Owner untuk mengatur ulang password Anda.</p>
                    <p class="mt-2 text-xs text-slate-500" x-text="remember ? 'Ingat saya: perangkat ini tidak diminta kode verifikasi lagi. Jangan dicentang di HP/komputer bersama.' : 'Setelah password benar, kode verifikasi dikirim ke email akun Anda.'">Setelah password benar, kode verifikasi dikirim ke email akun Anda.</p>

                    <button type="submit"
                        class="relative mt-5 lg:mt-6 h-[52px] lg:h-[54px] rounded-2xl text-on-accent font-bold text-[15.5px] flex items-center justify-center hover:brightness-110 active:scale-[0.99] transition"
                        style="background: linear-gradient(90deg, #0B3B66 0%, #0B5A85 55%, #0E7490 100%); box-shadow: 0 10px 24px rgb(11 59 102 / 0.30)">
                        Masuk
                        <svg class="absolute right-5 w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M13 6l6 6-6 6" /></svg>
                    </button>

                    <div class="mt-4 flex items-center gap-3 text-xs text-slate-500" aria-hidden="true">
                        <span class="flex-1 border-t border-slate-800"></span>atau<span class="flex-1 border-t border-slate-800"></span>
                    </div>

                    <!-- Sidik jari / Face ID / PIN HP: tanpa mengetik email -->
                    <button type="button" data-passkey-login x-show="passkeyOk" x-cloak @click="passkeyLogin()" :disabled="busy"
                        class="mt-4 h-[50px] rounded-2xl font-semibold text-[15px] flex items-center justify-center gap-2.5 border border-cyan-500/40 bg-cyan-500/10 text-cyan-300 hover:bg-cyan-500/20 disabled:opacity-60 transition">
                        <svg x-show="!busy" class="w-[22px] h-[22px]" fill="none" stroke="currentColor" stroke-width="1.7" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 11c0 3.5-1 6.5-2.6 9M7.5 8.6A5 5 0 0117 11c0 1.5-.1 3-.4 4.4M4.6 15.5C4.9 14 5 12.5 5 11a7 7 0 0111.8-5.1M19 11c0 2.8-.4 5.4-1.2 7.6M12 7a4 4 0 00-4 4c0 2.7-.5 5.2-1.5 7.4M15.3 19.6c.3-1 .5-2 .6-3" /></svg>
                        <svg x-show="busy" x-cloak class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-opacity=".25" stroke-width="3"/><path d="M21 12a9 9 0 00-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"/></svg>
                        <span x-text="busy ? 'Menunggu sidik jari...' : 'Masuk dengan sidik jari / passkey'">Masuk dengan sidik jari / passkey</span>
                    </button>
                    <p x-show="passkeyError" x-cloak x-text="passkeyError" role="alert" class="mt-2 text-xs text-red-400"></p>

                    @if ($googleEnabled ?? false)
                        <a href="{{ route('auth.google') }}" :href="@js(route('auth.google')) + (remember ? '?remember=1' : '')" data-google-login
                            class="mt-3 h-[50px] rounded-2xl font-semibold text-[15px] flex items-center justify-center gap-3 border hover:brightness-95 transition"
                            style="background:#ffffff; color:#1f1f1f; border-color:#dadce0">
                            <svg class="w-5 h-5" viewBox="0 0 48 48" aria-hidden="true"><path fill="#FFC107" d="M43.6 20.5H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 12.9 4 4 12.9 4 24s8.9 20 20 20 20-8.9 20-20c0-1.3-.1-2.4-.4-3.5z"/><path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.8 1.2 7.9 3.1l5.7-5.7C34 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/><path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-8l-6.5 5C9.5 39.6 16.2 44 24 44z"/><path fill="#1976D2" d="M43.6 20.5H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C37 39.2 44 34 44 24c0-1.3-.1-2.4-.4-3.5z"/></svg>
                            Masuk dengan Google
                        </a>
                    @endif

                    <div class="h-5 md:h-0 flex-none" aria-hidden="true"></div>
                    <p class="mt-auto md:mt-7 pt-4 border-t border-slate-800 text-center text-xs lg:text-[12.5px] text-slate-400">
                        @if ($googleEnabled ?? false)
                            Belum punya akun? Klik <span class="font-semibold text-cyan-400">Masuk dengan Google</span>, lalu tunggu disetujui Owner.
                        @else
                            Belum punya akun? <span class="font-semibold text-cyan-400">Minta ke Owner</span> untuk dibuatkan.
                        @endif
                    </p>
                </form>
            </div>
        </section>
    </div>
</div>
</x-guest-layout>
