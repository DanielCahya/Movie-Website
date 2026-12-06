@props([
    'title' => null,
    'metaDescription' => null,
    'ogImage' => null,
    'ogType' => null,
    'schema' => null,
])
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    
    <!-- Boxicons for standard icons if needed -->
    <link href='https://unpkg.com/boxicons@2.0.7/css/boxicons.min.css' rel='stylesheet'>
    
    <!-- Tailwind CSS (via CDN for immediate rendering without Webpack) -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        brand: {
                            DEFAULT: '#06b6d4', // Cyan accent
                            dark: '#0f766e',    // Teal button
                            bg: '#0f172a',      // Dark slate background
                            card: '#1e293b',    // Slightly lighter card
                        }
                    },
                    fontFamily: {
                        sans: ['Inter', 'sans-serif'],
                    }
                }
            }
        }
    </script>
    
    <livewire:styles />
    
    <!-- Alpine.js -->
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>

    <!-- GSAP for Animations -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.4/gsap.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.4/ScrollTrigger.min.js"></script>

    <!-- Global GSAP Animations -->
    <script>
        document.addEventListener("DOMContentLoaded", (event) => {
            gsap.registerPlugin(ScrollTrigger);
        });
    </script>
    <style>
        /* Card hover focus/edge highlight matching search input ring */
        .spotlight-card:focus-visible {
            outline: none;
        }

        /* ── Branded Filter Select & Rounded Picker ── */
        select.filter-select {
            color-scheme: dark;
        }
        @supports (appearance: base-select) {
            select.filter-select,
            select.filter-select::picker(select) {
                appearance: base-select;
            }
            select.filter-select {
                display: flex;
                align-items: center;
                justify-content: space-between;
                width: 100%;
                padding-inline-end: 0.875rem;
            }
            select.filter-select ~ .select-chevron {
                display: none;
            }
            select.filter-select::picker-icon {
                color: #9ca3af;
                margin-inline-start: auto;
                transition: transform 200ms cubic-bezier(0.16, 1, 0.3, 1), color 180ms ease;
            }
            select.filter-select:open::picker-icon {
                transform: rotate(180deg);
                color: #06b6d4;
            }
            select.filter-select::picker(select) {
                background-color: #0f172a;
                color: #f8fafc;
                border: 1px solid rgba(51, 65, 85, 0.9);
                border-radius: 0.75rem;
                padding: 0.375rem;
                margin-block: 0.375rem;
                min-inline-size: anchor-size(width);
                max-block-size: 18rem;
                scrollbar-color: rgba(148, 163, 184, 0.35) transparent;
                box-shadow: 0 20px 35px -8px rgba(0, 0, 0, 0.65), 0 0 0 1px rgba(255, 255, 255, 0.05);
                opacity: 0;
                transform: translateY(-4px);
                transition:
                    display 180ms,
                    overlay 180ms,
                    opacity 180ms cubic-bezier(0.16, 1, 0.3, 1),
                    transform 180ms cubic-bezier(0.16, 1, 0.3, 1);
                transition-behavior: allow-discrete;
            }
            select.filter-select:open::picker(select) {
                opacity: 1;
                transform: translateY(0);
            }
            @starting-style {
                select.filter-select:open::picker(select) {
                    opacity: 0;
                    transform: translateY(-4px);
                }
            }
            select.filter-select option {
                padding: 0.5rem 0.75rem;
                border-radius: 0.5rem;
                color: #e2e8f0;
                font-size: 0.875rem;
                cursor: pointer;
                transition: background-color 140ms ease, color 140ms ease;
            }
            select.filter-select option:hover,
            select.filter-select option:focus-visible {
                background-color: rgba(6, 182, 212, 0.14);
                color: #ffffff;
            }
            select.filter-select option:checked {
                background-color: rgba(6, 182, 212, 0.2);
                color: #22d3ee;
                font-weight: 600;
            }
            select.filter-select option::checkmark {
                color: #06b6d4;
                margin-inline-end: 0.375rem;
            }
            @media (prefers-reduced-motion: reduce) {
                select.filter-select::picker(select),
                select.filter-select::picker-icon {
                    transition: none;
                }
            }
            @media (forced-colors: active) {
                select.filter-select::picker(select) {
                    border: 1px solid CanvasText;
                }
                select.filter-select option:checked {
                    outline: 2px solid Highlight;
                }
            }
        }

        :root {
            --nav-link-color: rgba(203, 213, 225, 0.78);
            --nav-link-hover-color: #ffffff;
            --nav-link-hover-line: rgba(255, 255, 255, 0.45);
            --nav-link-active-color: #ffffff;
            --nav-accent: #06b6d4;
            --nav-focus-ring: #22d3ee;
        }

        /* ── Navbar Plain Text Links & Clean Underline Indicator ── */
        .nav-list {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin: 0;
            padding: 0;
            list-style: none;
        }
        .nav-link {
            position: relative;
            display: inline-flex;
            align-items: center;
            padding: 0.5rem 0.75rem;
            font-size: 0.9375rem;
            font-weight: 500;
            line-height: 1.25rem;
            color: var(--nav-link-color);
            text-decoration: none;
            white-space: nowrap;
            border-radius: 0.25rem;
            transition: color 180ms ease-out;
        }
        .nav-link::after {
            content: '';
            position: absolute;
            left: 0.75rem;
            right: 0.75rem;
            bottom: 0.2rem;
            height: 0;
            border-bottom: 2px solid transparent;
            transform: scaleX(0);
            transform-origin: center;
            opacity: 0;
            pointer-events: none;
            transition: opacity 180ms ease-out, border-color 180ms ease-out;
        }
        @media (prefers-reduced-motion: no-preference) {
            .nav-link {
                transition: color 180ms ease-out, scale 150ms cubic-bezier(0.22, 1, 0.36, 1);
            }
            .nav-link::after {
                transition: transform 220ms cubic-bezier(0.22, 1, 0.36, 1), opacity 180ms ease-out, border-color 180ms ease-out;
            }
            .nav-link:active {
                scale: 0.97;
            }
        }
        .nav-link:not([aria-current="page"], .active):hover {
            color: var(--nav-link-hover-color);
        }
        .nav-link:not([aria-current="page"], .active):hover::after {
            border-bottom-color: var(--nav-link-hover-line);
            transform: scaleX(1);
            opacity: 1;
        }
        .nav-link:is([aria-current="page"], .active) {
            color: var(--nav-link-active-color);
            font-weight: 600;
        }
        .nav-link:is([aria-current="page"], .active)::after {
            border-bottom-color: var(--nav-accent);
            transform: scaleX(1);
            opacity: 1;
        }
        .nav-link:focus-visible,
        .nav-link-mobile:focus-visible,
        .nav-menu-toggle:focus-visible {
            outline: 2px solid var(--nav-focus-ring);
            outline-offset: 2px;
        }
        /* Mobile navigation links */
        .nav-link-mobile {
            display: block;
            padding: 0.5rem 0.75rem;
            font-size: 0.9375rem;
            font-weight: 500;
            border-radius: 0.25rem;
            color: var(--nav-link-color);
            text-decoration: none;
            border-left: 2px solid transparent;
            transition: color 180ms ease-out, border-color 180ms ease-out;
        }
        .nav-link-mobile:not([aria-current="page"], .active):hover {
            color: var(--nav-link-hover-color);
            border-left-color: var(--nav-link-hover-line);
        }
        .nav-link-mobile:is([aria-current="page"], .active) {
            color: var(--nav-accent);
            border-left-color: var(--nav-accent);
            font-weight: 600;
        }
        @media (forced-colors: active) {
            .nav-link:not([aria-current="page"], .active):hover::after {
                border-bottom-color: Highlight;
            }
            .nav-link:is([aria-current="page"], .active)::after {
                border-bottom-color: Highlight;
            }
            .nav-link-mobile:not([aria-current="page"], .active):hover,
            .nav-link-mobile:is([aria-current="page"], .active) {
                border-left-color: Highlight;
            }
            .nav-link:focus-visible,
            .nav-link-mobile:focus-visible,
            .nav-menu-toggle:focus-visible {
                outline: 2px solid Highlight;
            }
        }
    </style>
    @php
        $pageTitle = $title ?? (trim($__env->yieldContent('title')) ?: 'Galiwe');
        $pageDesc = $metaDescription ?? (trim($__env->yieldContent('meta_description')) ?: 'Discover and track the best movies and TV shows on Galiwe.');
        $pageOgImage = $ogImage ?? (trim($__env->yieldContent('og_image')) ?: asset('default-og.jpg'));
        $pageOgType = $ogType ?? (trim($__env->yieldContent('og_type')) ?: 'website');
    @endphp
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDesc }}">
    <meta name="view-transition" content="same-origin" />
    
    <!-- Open Graph / Social Media -->
    <meta property="og:type" content="{{ $pageOgType }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDesc }}">
    <meta property="og:image" content="{{ $pageOgImage }}">

    <!-- Twitter -->
    <meta property="twitter:card" content="summary_large_image">
    <meta property="twitter:url" content="{{ url()->current() }}">
    <meta property="twitter:title" content="{{ $pageTitle }}">
    <meta property="twitter:description" content="{{ $pageDesc }}">
    <meta property="twitter:image" content="{{ $pageOgImage }}">

    <!-- Schema.org Structured Data -->
    @if(isset($schema))
        {!! $schema !!}
    @else
        @yield('schema')
    @endif
</head>
<body class="bg-brand-bg text-white font-sans antialiased min-h-screen flex flex-col">

    <!-- Navigation Bar -->
    <nav x-data="{ mobileMenuOpen: false }" aria-label="Primary" class="fixed top-0 left-0 w-full z-50 bg-brand-bg/60 backdrop-blur-xl border-b border-white/10 transition-all duration-300 shadow-[0_4px_30px_rgba(0,0,0,0.1)]">
        <div class="w-full px-4 sm:px-8 lg:px-12 xl:px-16">
            <div class="flex items-center justify-between h-16">
                <!-- Mobile Menu Button & Logo -->
                <div class="flex items-center gap-3 md:hidden">
                    <button type="button" @click="mobileMenuOpen = !mobileMenuOpen" :aria-expanded="mobileMenuOpen.toString()" aria-controls="mobile-nav-menu" aria-label="Toggle menu" class="nav-menu-toggle text-gray-300 hover:text-white rounded-lg p-1">
                        <i class='bx text-2xl' aria-hidden="true" :class="mobileMenuOpen ? 'bx-x' : 'bx-menu'"></i>
                    </button>
                    <a wire:navigate.hover href="{{ url('home') }}" class="text-xl font-bold tracking-tighter text-white">
                        Ga<span class="text-brand">li</span>we
                    </a>
                </div>

                <!-- Desktop Logo -->
                <div class="hidden md:flex flex-shrink-0 items-center">
                    <a wire:navigate.hover href="{{ url('home') }}" class="text-2xl font-bold tracking-tighter text-white">
                        Ga<span class="text-brand">li</span>we
                    </a>
                </div>
                
                <!-- Desktop Menu -->
                <div class="hidden md:flex flex-grow justify-center">
                    <ul class="nav-list">
                        <li><a wire:navigate.hover href="{{ url('home') }}" @if(request()->is('home') || request()->is('/')) aria-current="page" @endif class="nav-link {{ request()->is('home') || request()->is('/') ? 'active' : '' }}">Home</a></li>
                        <li><a wire:navigate.hover href="{{ url('tvshow') }}" @if(request()->is('tvshow')) aria-current="page" @endif class="nav-link {{ request()->is('tvshow') ? 'active' : '' }}">TV Shows</a></li>
                        <li><a wire:navigate.hover href="{{ url('movieList') }}" @if(request()->is('movieList')) aria-current="page" @endif class="nav-link {{ request()->is('movieList') ? 'active' : '' }}">Movies</a></li>
                        <li><a wire:navigate.hover href="{{ url('animation') }}" @if(request()->is('animation')) aria-current="page" @endif class="nav-link {{ request()->is('animation') ? 'active' : '' }}">Anime</a></li>
                        <li><a wire:navigate.hover href="{{ route('forum.index') }}" @if(request()->is('forum*')) aria-current="page" @endif class="nav-link {{ request()->is('forum*') ? 'active' : '' }}">Community</a></li>
                        @if(auth()->check() && in_array(auth()->user()->role, ['admin', 'superadmin']))
                        <li><a wire:navigate.hover href="{{ url('admin') }}" @if(request()->is('admin*')) aria-current="page" @endif class="nav-link {{ request()->is('admin*') ? 'active' : '' }}">Admin</a></li>
                        @endif
                    </ul>
                </div>
                
                <!-- Right Side Actions -->
                <div class="flex items-center space-x-4">
                    <!-- Search Bar (Livewire component) -->
                    <div class="hidden md:block">
                        <livewire:search />
                    </div>
                    
                    @auth
                    <!-- User Dropdown Menu -->
                    <div class="relative ml-4 pl-4 border-l border-white/10" x-data="{ open: false }">
                        <button @click="open = !open" @click.away="open = false" class="flex items-center gap-2 text-white hover:text-brand transition-colors group focus:outline-none">
                            @if(Auth::user()->avatar)
                                <img src="{{ asset('storage/' . Auth::user()->avatar) }}" alt="Avatar" class="w-9 h-9 rounded-full border border-white/20 group-hover:border-brand transition-colors object-cover shadow-sm">
                            @else
                                <div class="w-9 h-9 rounded-full bg-brand-card border border-white/20 group-hover:border-brand flex items-center justify-center text-sm font-bold text-brand transition-colors uppercase shadow-sm">
                                    {{ substr(Auth::user()->username, 0, 1) }}
                                </div>
                            @endif
                            <i class='bx bx-chevron-down text-xl text-gray-400 group-hover:text-brand transition-colors' :class="{'rotate-180': open}"></i>
                        </button>

                        <!-- Dropdown Content -->
                        <div x-show="open" 
                             x-transition:enter="transition ease-out duration-100"
                             x-transition:enter-start="transform opacity-0 scale-95"
                             x-transition:enter-end="transform opacity-100 scale-100"
                             x-transition:leave="transition ease-in duration-75"
                             x-transition:leave-start="transform opacity-100 scale-100"
                             x-transition:leave-end="transform opacity-0 scale-95"
                             class="absolute right-0 mt-3 w-52 bg-brand-card border border-gray-700 rounded-xl shadow-2xl overflow-hidden z-50 py-1"
                             style="display: none;">
                            
                            <a wire:navigate.hover href="{{ route('profile.show', Auth::user()->username) }}" class="flex items-center gap-3 px-4 py-3 text-sm text-gray-300 hover:text-white hover:bg-white/5 transition-colors border-b border-gray-700/50">
                                <i class='bx bx-user-circle text-lg text-brand'></i> Public Profile
                            </a>
                            <a wire:navigate.hover href="{{ route('profile.edit') }}" class="flex items-center gap-3 px-4 py-3 text-sm text-gray-300 hover:text-white hover:bg-white/5 transition-colors border-b border-gray-700/50">
                                <i class='bx bx-cog text-lg text-brand'></i> Settings
                            </a>
                            <form method="POST" action="{{ route('logout') }}" class="m-0">
                                @csrf
                                <button type="submit" class="w-full flex items-center gap-3 px-4 py-3 text-sm text-red-400 hover:text-red-300 hover:bg-red-500/10 transition-colors text-left">
                                    <i class='bx bx-log-out text-lg'></i> Sign Out
                                </button>
                            </form>
                        </div>
                    </div>
                    @else
                    <!-- Login / Register -->
                    <div class="flex items-center space-x-4 ml-2">
                        <a wire:navigate.hover href="{{ url('login') }}" class="text-gray-300 hover:text-white text-base font-medium transition-colors">Login</a>
                        <a wire:navigate.hover href="{{ url('login?register=true') }}" class="bg-brand hover:bg-cyan-400 text-white px-5 py-2 rounded-full text-base font-bold transition-colors shadow-lg shadow-brand/20">Sign Up</a>
                    </div>
                    @endauth
                </div>
            </div>
        </div>

        <!-- Mobile Menu Dropdown -->
        <div id="mobile-nav-menu"
             x-show="mobileMenuOpen" 
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 -translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-2"
             class="md:hidden absolute top-16 left-0 w-full bg-brand-card border-b border-white/10 shadow-2xl z-40"
             style="display: none;">
            <div class="px-4 py-4 space-y-1 flex flex-col">
                <livewire:search />
                <ul class="pt-2 space-y-1 list-none m-0 p-0">
                    <li><a wire:navigate.hover href="{{ url('home') }}" @if(request()->is('home') || request()->is('/')) aria-current="page" @endif class="nav-link-mobile {{ request()->is('home') || request()->is('/') ? 'active' : '' }}">Home</a></li>
                    <li><a wire:navigate.hover href="{{ url('tvshow') }}" @if(request()->is('tvshow')) aria-current="page" @endif class="nav-link-mobile {{ request()->is('tvshow') ? 'active' : '' }}">TV Shows</a></li>
                    <li><a wire:navigate.hover href="{{ url('movieList') }}" @if(request()->is('movieList')) aria-current="page" @endif class="nav-link-mobile {{ request()->is('movieList') ? 'active' : '' }}">Movies</a></li>
                    <li><a wire:navigate.hover href="{{ url('animation') }}" @if(request()->is('animation')) aria-current="page" @endif class="nav-link-mobile {{ request()->is('animation') ? 'active' : '' }}">Anime</a></li>
                    <li><a wire:navigate.hover href="{{ route('forum.index') }}" @if(request()->is('forum*')) aria-current="page" @endif class="nav-link-mobile {{ request()->is('forum*') ? 'active' : '' }}">Community</a></li>
                    @if(auth()->check() && in_array(auth()->user()->role, ['admin', 'superadmin']))
                    <li><a wire:navigate.hover href="{{ url('admin') }}" @if(request()->is('admin*')) aria-current="page" @endif class="nav-link-mobile {{ request()->is('admin*') ? 'active' : '' }}">Admin</a></li>
                    @endif
                </ul>
                
                @guest
                <div class="pt-4 mt-2 border-t border-white/10 flex flex-col gap-3">
                    <a wire:navigate.hover href="{{ url('login') }}" class="text-center text-gray-300 hover:text-white text-base font-medium transition-colors py-2">Login</a>
                    <a wire:navigate.hover href="{{ url('login?register=true') }}" class="text-center bg-brand hover:bg-cyan-400 text-white px-5 py-2 rounded-full text-base font-bold transition-colors">Sign Up</a>
                </div>
                @endguest
            </div>
        </div>
    </nav>

    <!-- Main Content -->
    <main class="flex-grow pt-16">
        {{ $slot }}
    </main>

    <!-- Footer -->
    <footer class="mt-auto border-t border-gray-800 bg-brand-bg/95 backdrop-blur-md text-gray-400 py-10 relative z-20">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div class="flex flex-col md:flex-row items-center justify-between gap-6">
                <!-- Branding & Legal Links -->
                <div class="flex flex-col items-center md:items-start text-center md:text-left space-y-2">
                    <div class="flex items-center space-x-2">
                        <span class="text-xl font-black tracking-wider text-white">GALI<span class="text-brand">WE</span></span>
                    </div>
                    <p class="text-xs text-gray-500">© {{ date('Y') }} Movie Discovery. All rights reserved.</p>
                    <div class="flex items-center space-x-4 text-xs pt-1">
                        <a href="{{ route('privacy') }}" class="hover:text-brand transition-colors">Privacy Policy</a>
                        <span>•</span>
                        <a href="{{ route('terms') }}" class="hover:text-brand transition-colors">Terms of Service</a>
                        <span>•</span>
                        <a href="{{ url('sitemap.xml') }}" class="hover:text-brand transition-colors">Sitemap</a>
                    </div>
                </div>

                <!-- TMDB Attribution -->
                <div class="flex items-center space-x-4 bg-brand-card/60 border border-gray-800 rounded-xl p-4 max-w-md">
                    <img src="https://www.themoviedb.org/assets/2/v4/logos/v2/blue_square_2-d537fb228cf3ded904ef09b136fe3fec72548ebc1fea3fbbd1ad9e36364db38b.svg" alt="TMDB Logo" class="h-8 w-auto flex-none">
                    <p class="text-[11px] text-gray-400 leading-tight">
                        This product uses the TMDB API but is not endorsed or certified by TMDB.
                    </p>
                </div>
            </div>
        </div>
    </footer>

    <livewire:scripts />
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script defer src="{{ asset('js/app.js') }}"></script>
</body>
</html>