<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Publyse') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script defer src="https://unpkg.com/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <link rel="icon" href="{{ asset('favicon.ico') }}" type="image/x-icon" />
    <style>[x-cloak] { display: none !important; }</style>

</head>
<body class="font-sans antialiased">
    <div class="min-h-screen bg-gray-100 dark:bg-gray-900 flex flex-col">

        <!-- Navbar Utama -->
        <nav x-data="{ open: false }" class="bg-white dark:bg-gray-800 border-b border-gray-100 dark:border-gray-700">
            <!-- Konten Navbar -->
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex justify-between h-16">
                    <div class="flex">
                        <!-- Logo -->
                        <div class="shrink-0 flex items-center">
                            <a href="{{ Auth::check() ? route('dashboard') : '/' }}">
                                <h1 class="font-bold text-lg text-gray-800 dark:text-gray-200">PUBLYSE</h1>
                            </a>
                        </div>

                        <!-- Menu Navigasi untuk Desktop - Hanya tampil jika sudah login -->
                        @auth
                        <div class="hidden space-x-8 sm:-my-px sm:ml-10 sm:flex">
                            <a href="{{ route('dashboard') }}" class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('dashboard') ? 'border-indigo-400 text-gray-900' : 'border-transparent text-gray-500 hover:border-gray-300' }} text-sm font-medium leading-5 transition duration-150 ease-in-out">
                                Dashboard
                            </a>
                            <a href="{{ route('publications.index') }}" class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('publications.*') ? 'border-indigo-400 text-gray-900' : 'border-transparent text-gray-500 hover:border-gray-300' }} text-sm font-medium leading-5 transition duration-150 ease-in-out">
                                Daftar Publikasi
                            </a>
                            @can('admin-access')
                            <a href="{{ route('arc.index') }}" class="inline-flex items-center px-1 pt-1 border-b-2 {{ request()->routeIs('arc.*') ? 'border-indigo-400 text-gray-900' : 'border-transparent text-gray-500 hover:border-gray-300' }} text-sm font-medium leading-5 transition duration-150 ease-in-out">
                                Pendaftaran ARC
                            </a>
                            @endcan
                        </div>
                        @endauth
                    </div>

                    <!-- Lonceng notifikasi di dalam sistem -->
                    @auth
                    <div class="relative flex items-center ml-auto"
                         x-data="notificationBell('{{ route('notifications.index') }}', '{{ route('notifications.readAll') }}', '{{ url('/notifications') }}')"
                         x-init="init()">
                        <button @click="toggle()" type="button" aria-label="Notifikasi"
                                class="relative inline-flex items-center justify-center p-2 rounded-md text-gray-500 dark:text-gray-400 hover:text-gray-700 dark:hover:text-gray-300 hover:bg-gray-100 dark:hover:bg-gray-700 focus:outline-none transition duration-150 ease-in-out">
                            <svg class="h-6 w-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
                            </svg>
                            <span x-show="unread > 0" x-cloak
                                  class="absolute top-0 right-0 inline-flex items-center justify-center px-1.5 py-0.5 text-xs font-bold leading-none text-white bg-red-600 rounded-full"
                                  x-text="unread > 99 ? '99+' : unread"></span>
                        </button>

                        <div x-show="open" x-cloak @click.away="open = false"
                             class="absolute right-0 top-full mt-2 w-80 rounded-md shadow-lg bg-white dark:bg-gray-800 ring-1 ring-black ring-opacity-5 z-50 flex flex-col"
                             style="max-width: calc(100vw - 2rem); max-height: 24rem;">
                            <div class="flex items-center justify-between px-4 py-3 border-b border-gray-100 dark:border-gray-700">
                                <span class="text-sm font-semibold text-gray-800 dark:text-gray-200">Notifikasi</span>
                                <button x-show="unread > 0" @click="markAllRead()" type="button"
                                        class="text-xs font-medium text-indigo-600 hover:text-indigo-800">
                                    Tandai semua dibaca
                                </button>
                            </div>
                            <div class="overflow-y-auto">
                                <p x-show="loading && items.length === 0" class="px-4 py-6 text-sm text-center text-gray-500">Memuat notifikasi...</p>
                                <p x-show="!loading && items.length === 0" class="px-4 py-6 text-sm text-center text-gray-500">Belum ada notifikasi.</p>
                                <template x-for="item in items" :key="item.id">
                                    <button @click="openItem(item)" type="button"
                                            class="block w-full text-left px-4 py-3 border-b border-gray-50 dark:border-gray-700 hover:bg-gray-50 dark:hover:bg-gray-700"
                                            :class="item.is_read ? 'bg-white dark:bg-gray-800' : 'bg-indigo-50 dark:bg-gray-700'">
                                        <span class="flex items-start">
                                            <span x-show="!item.is_read" class="mt-1.5 mr-2 shrink-0 h-2 w-2 rounded-full bg-indigo-600"></span>
                                            <span class="min-w-0">
                                                <span class="block text-sm font-semibold text-gray-800 dark:text-gray-200" x-text="item.title"></span>
                                                <span class="block text-sm text-gray-600 dark:text-gray-300" x-text="item.message"></span>
                                                <span class="block mt-1 text-xs text-gray-400" x-text="item.time_label"></span>
                                            </span>
                                        </span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                    @endauth

                    <!-- Area kanan navbar -->
                    <div class="hidden sm:flex sm:items-center sm:ml-6">
                        @auth
                        <!-- Dropdown Pengguna - Jika sudah login -->
                        <div class="relative" x-data="{ open: false }">
                            <button @click="open = ! open" class="inline-flex items-center px-3 py-2 border border-transparent text-sm leading-4 font-medium rounded-md text-gray-500 dark:text-gray-400 bg-white dark:bg-gray-800 hover:text-gray-700 dark:hover:text-gray-300 focus:outline-none transition ease-in-out duration-150">
                                <div>{{ Auth::user()->fullname }}</div>
                                <div class="ml-1">
                                    <svg class="fill-current h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M5.293 7.293a1 1 0 011.414 0L10 10.586l3.293-3.293a1 1 0 111.414 1.414l-4 4a1 1 0 01-1.414 0l-4-4a1 1 0 010-1.414z" clip-rule="evenodd" />
                                    </svg>
                                </div>
                            </button>

                            <!-- Konten Dropdown -->
                            <div x-show="open" @click.away="open = false" class="absolute right-0 mt-2 w-48 rounded-md shadow-lg py-1 bg-white ring-1 ring-black ring-opacity-5 z-50">
                                <a href="#" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Profil</a>
                                <a href="#" class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">Bantuan</a>
                                <div class="border-t border-gray-100"></div>
                                <!-- Logout Form -->
                                <form method="POST" action="{{ route('logout') }}">
                                    @csrf
                                    <button type="submit" class="block w-full text-left px-4 py-2 text-sm text-gray-700 hover:bg-gray-100">
                                        Logout
                                    </button>
                                </form>
                            </div>
                        </div>
                        @else
                        <!-- Tombol Login - Jika belum login -->
                        <div class="flex items-center space-x-4">
                            <a href="{{ route('login') }}" class="inline-flex items-center px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-medium rounded-md transition duration-150 ease-in-out">
                                Login
                            </a>
                        </div>
                        @endauth
                    </div>

                    <!-- Hamburger Menu untuk Mobile -->
                    <div class="-mr-2 flex items-center sm:hidden">
                        <button @click="open = ! open" class="inline-flex items-center justify-center p-2 rounded-md text-gray-400 hover:text-gray-500 hover:bg-gray-100 focus:outline-none focus:bg-gray-100 focus:text-gray-500 transition duration-150 ease-in-out">
                            <svg class="h-6 w-6" stroke="currentColor" fill="none" viewBox="0 0 24 24">
                                <path :class="{'hidden': open, 'inline-flex': ! open }" class="inline-flex" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16" />
                                <path :class="{'hidden': ! open, 'inline-flex': open }" class="hidden" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Menu Navigasi Mobile (Responsive) -->
            <div :class="{'block': open, 'hidden': ! open}" class="hidden sm:hidden">
                @auth
                <div class="pt-2 pb-3 space-y-1">
                    <a href="{{ route('dashboard') }}" class="block pl-3 pr-4 py-2 border-l-4 {{ request()->routeIs('dashboard') ? 'border-indigo-400 bg-indigo-50' : 'border-transparent text-gray-600 hover:bg-gray-50' }} text-base font-medium">Dashboard</a>
                    <a href="{{ route('publications.index') }}" class="block pl-3 pr-4 py-2 border-l-4 {{ request()->routeIs('publications.*') ? 'border-indigo-400 bg-indigo-50' : 'border-transparent text-gray-600 hover:bg-gray-50' }} text-base font-medium">Daftar Publikasi</a>
                    @can('admin-access')
                    <a href="{{ route('arc.index') }}" class="block pl-3 pr-4 py-2 border-l-4 {{ request()->routeIs('arc.*') ? 'border-indigo-400 bg-indigo-50' : 'border-transparent text-gray-600 hover:bg-gray-50' }} text-base font-medium">Pendaftaran ARC</a>
                    @endcan
                </div>

                <!-- Opsi Pengguna Mobile -->
                <div class="pt-4 pb-1 border-t border-gray-200">
                    <div class="px-4">
                        <div class="font-medium text-base text-gray-800">{{ Auth::user()->fullname }}</div>
                        <div class="font-medium text-sm text-gray-500">{{ Auth::user()->email }}</div>
                    </div>
                    <div class="mt-3 space-y-1">
                        <a href="#" class="block pl-3 pr-4 py-2 text-base font-medium text-gray-600 hover:bg-gray-50">Profil</a>
                        <a href="#" class="block pl-3 pr-4 py-2 text-base font-medium text-gray-600 hover:bg-gray-50">Bantuan</a>
                        <!-- Logout Form -->
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full text-left pl-3 pr-4 py-2 text-base font-medium text-gray-600 hover:bg-gray-50">
                                Logout
                            </button>
                        </form>
                    </div>
                </div>
                @else
                <!-- Menu Mobile untuk Guest -->
                <div class="pt-2 pb-3 space-y-1">
                    <a href="{{ route('login') }}" class="block pl-3 pr-4 py-2 border-l-4 border-transparent text-gray-600 hover:bg-gray-50 text-base font-medium">Login</a>
                </div>
                @endauth
            </div>
        </nav>

        <!-- Page Content -->
        <main class="flex-1">
            @yield('content')
        </main>

        <!-- Footer -->
        <footer class="bg-white dark:bg-gray-800 border-t border-gray-100 dark:border-gray-700">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">
                <div class="flex flex-col md:flex-row justify-between items-center space-y-4 md:space-y-0">
                    <!-- Left Side - Brand and Version -->
                    <div class="flex flex-col md:flex-row items-center md:items-start space-y-2 md:space-y-0 md:space-x-4">
                        <div class="flex items-center space-x-3">
                            <h2 class="font-bold text-xl text-gray-800 dark:text-gray-200">PUBLYSE</h2>
                            <div class="w-1 h-6 bg-indigo-500 rounded-full"></div>
                        </div>
                        <div class="inline-flex items-center px-3 py-1 bg-indigo-50 dark:bg-indigo-900/20 rounded-full">
                            <span class="text-sm font-medium text-indigo-700 dark:text-indigo-300">Versi 1.0.0</span>
                        </div>
                    </div>

                    <!-- Right Side - Copyright -->
                    <div class="text-center md:text-right">
                        <p class="text-gray-600 dark:text-gray-400 font-medium">Copyright © 2025</p>
                        <p class="text-lg font-semibold text-gray-800 dark:text-gray-200">
                            BPS Kota Padang Panjang
                        </p>
                    </div>
                </div>
            </div>
        </footer>

    </div>

    @auth
    <script>
        // Lonceng notifikasi: ambil daftar + jumlah belum dibaca,
        // perbarui berkala tiap 60 detik dan setiap panel dibuka.
        function notificationBell(indexUrl, readAllUrl, baseUrl) {
            return {
                open: false,
                loading: false,
                unread: 0,
                items: [],
                init() {
                    this.load();
                    setInterval(() => this.load(), 60000);
                },
                toggle() {
                    this.open = !this.open;
                    if (this.open) this.load();
                },
                async load() {
                    this.loading = true;
                    try {
                        const res = await fetch(indexUrl, { headers: { 'Accept': 'application/json' } });
                        if (!res.ok) return;
                        const data = await res.json();
                        this.unread = data.unread_count || 0;
                        this.items = data.notifications || [];
                    } catch (e) {
                        // Diam saja; percobaan berikutnya saat polling.
                    } finally {
                        this.loading = false;
                    }
                },
                csrf() {
                    return document.querySelector('meta[name="csrf-token"]').content;
                },
                async openItem(item) {
                    try {
                        await fetch(baseUrl + '/' + item.id + '/read', {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() }
                        });
                    } catch (e) {}
                    if (item.url) {
                        window.location.href = item.url;
                    } else {
                        item.is_read = true;
                        this.load();
                    }
                },
                async markAllRead() {
                    try {
                        await fetch(readAllUrl, {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf() }
                        });
                    } catch (e) {}
                    this.items.forEach(i => i.is_read = true);
                    this.unread = 0;
                }
            };
        }
    </script>
    @endauth
</body>
</html>
