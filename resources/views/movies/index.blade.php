<x-indexLay>
    <!-- HERO SECTION -->
    @if(count($topRated) > 0)
    <div x-data="{ activeIndex: 0, interval: null, slides: {{ min(5, count($topRated)) }} }"
         x-init="interval = setInterval(() => { activeIndex = (activeIndex + 1) % slides }, 5000)"
         class="relative w-full h-[85vh] min-h-[600px] flex items-center justify-start overflow-hidden bg-brand-bg">
        
        @foreach(array_slice($topRated, 0, 5) as $index => $hero)
        <div x-show="activeIndex === {{ $index }}" 
             x-transition:enter="transition ease-out duration-1000"
             x-transition:enter-start="opacity-0 scale-105"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-1000"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-105"
             class="absolute inset-0 w-full h-full"
             style="display: {{ $index === 0 ? 'block' : 'none' }};"
        >
            <!-- Background Image -->
            <img src="{{ 'https://image.tmdb.org/t/p/original/' . ltrim($hero['backdrop_path'] ?? $hero['poster_path'] ?? '', '/') }}" alt="{{ $hero['title'] ?? 'Title' }}" class="absolute inset-0 w-full h-full object-cover object-top opacity-60">
            <!-- Gradients for blending -->
            <div class="absolute inset-0 bg-gradient-to-r from-brand-bg via-brand-bg/80 to-transparent z-0"></div>
            <div class="absolute inset-0 bg-gradient-to-t from-brand-bg via-transparent to-transparent z-0"></div>
            
            <!-- Hero Content -->
            <div class="absolute inset-0 flex items-center justify-start z-10 hero-content">
                <div class="w-full px-4 sm:px-8 lg:px-12 xl:px-16 pt-20">
                    <div class="max-w-3xl">
                        <h1 class="text-5xl md:text-7xl font-black text-white uppercase tracking-wider mb-2 drop-shadow-lg">
                            {{ $hero['title'] ?? 'Untitled' }}
                        </h1>
                        
                        <div class="flex items-center space-x-4 mb-6 text-sm md:text-base font-medium">
                            <div class="flex items-center space-x-1 text-yellow-500">
                                <i class='bx bxs-star'></i>
                                <span class="text-white">{{ $hero['vote_average'] ?? '0' }}</span>
                            </div>
                            <span class="text-gray-500">|</span>
                            <span class="text-gray-300">{{ isset($hero['release_date']) && !empty($hero['release_date']) ? \Carbon\Carbon::parse($hero['release_date'])->format('Y') : '' }}</span>
                            <span class="text-gray-500">|</span>
                            <div class="text-gray-300 space-x-2">
                                @foreach (array_slice($hero['genre_ids'] ?? [], 0, 3) as $genre)
                                    <span>{{$genres->get($genre) ?? ''}}@if (!$loop->last) <span class="text-gray-600 px-1">|</span> @endif</span>
                                @endforeach
                            </div>
                        </div>
                        
                        <p class="text-gray-400 text-sm md:text-base leading-relaxed mb-8 line-clamp-3 md:line-clamp-4 max-w-xl">
                            {{ $hero['overview'] ?? '' }}
                        </p>
                        
                        <div class="flex items-center space-x-4">
                            <a wire:navigate.hover href="{{ route('watch', ['type' => 'movie', 'id' => $hero['id'] ?? 0]) }}" class="flex items-center justify-center bg-brand-dark hover:bg-teal-600 text-white font-semibold py-3 px-8 rounded transition-colors shadow-lg shadow-brand-dark/30">
                                <i class='bx bx-info-circle text-2xl mr-2'></i>
                                Details
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        @endforeach

        <!-- Carousel Indicators -->
        <div class="absolute bottom-28 left-0 right-0 z-20 flex justify-center space-x-3">
            @foreach(array_slice($topRated, 0, 5) as $index => $hero)
            <button @click="activeIndex = {{ $index }}; clearInterval(interval); interval = setInterval(() => { activeIndex = (activeIndex + 1) % slides }, 5000)" 
                    :class="{'bg-brand w-8': activeIndex === {{ $index }}, 'bg-white/30 hover:bg-white/50 w-2': activeIndex !== {{ $index }}}"
                    class="h-2 rounded-full transition-all duration-300"></button>
            @endforeach
        </div>
    </div>
    @endif
    <!-- END HERO SECTION -->

    <!-- REUSABLE GRID CAROUSEL COMPONENT -->
    @php
        // Helper to render the movie card
        $renderCard = function($item, $type = 'movie', $genreMap = null) {
            $id = (int) ($item['id'] ?? 0);
            $rawTitle = (string) ($item['title'] ?? $item['name'] ?? 'Untitled');
            $safeTitle = htmlspecialchars($rawTitle, ENT_QUOTES, 'UTF-8');
            $rawPoster = (string) ($item['poster_path'] ?? '');
            $safePoster = htmlspecialchars(ltrim($rawPoster, '/'), ENT_QUOTES, 'UTF-8');
            $safeType = htmlspecialchars($type, ENT_QUOTES, 'UTF-8');
            $url = htmlspecialchars(route('watch', ['type' => $type, 'id' => $id]), ENT_QUOTES, 'UTF-8');
            $rawYear = isset($item['release_date']) ? \Carbon\Carbon::parse($item['release_date'])->format('Y') : 
                    (isset($item['first_air_date']) ? \Carbon\Carbon::parse($item['first_air_date'])->format('Y') : '');
            $safeYear = htmlspecialchars($rawYear, ENT_QUOTES, 'UTF-8');
            $safeRating = htmlspecialchars((string) ($item['vote_average'] ?? '0'), ENT_QUOTES, 'UTF-8');
            $imgSrc = $safePoster ? 'https://image.tmdb.org/t/p/w500/' . $safePoster : 'https://via.placeholder.com/500x750?text=No+Poster';
            
            return '
                <a href="'.$url.'" onclick="this.querySelector(\'img\').style.viewTransitionName = \'poster-'.$safeType.'-'.$id.'\'" class="movie-card flex-none w-36 md:w-48 xl:w-56 cursor-pointer snap-start opacity-0 transition-all duration-200 group focus-visible:outline-none">
                    <div x-data="{ loaded: false }" class="relative rounded-xl overflow-hidden mb-3 aspect-[2/3] bg-brand-card shadow-lg ring-1 ring-white/5 group-hover:ring-2 group-hover:ring-brand group-focus-visible:ring-2 group-focus-visible:ring-brand transition-all duration-200">
                        <!-- Skeleton Loader -->
                        <div x-show="!loaded" class="absolute inset-0 bg-gray-800 animate-pulse"></div>
                        
                        <img x-init="$el.complete && (loaded = true)" @load="loaded = true" :class="loaded ? \'opacity-100\' : \'opacity-0\'" src="'.$imgSrc.'" alt="'.$safeTitle.'" class="w-full h-full object-cover transition-opacity duration-500" loading="lazy">
                        <!-- Play Overlay -->
                        <div class="absolute inset-0 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center pointer-events-none">
                            <i class="bx bx-play-circle text-5xl text-brand drop-shadow-[0_4px_12px_rgba(0,0,0,0.85)]"></i>
                        </div>
                    </div>
                    <h3 class="text-white font-semibold text-sm md:text-base truncate" title="'.$safeTitle.'">'.$safeTitle.'</h3>
                    <div class="flex justify-between items-center text-xs text-gray-500 mt-1">
                        <span>'.$safeYear.'</span>
                        <div class="flex items-center text-yellow-500"><i class="bx bxs-star mr-1"></i>'.$safeRating.'</div>
                    </div>
                </a>
            ';
        };
    @endphp

    <div class="w-full px-4 sm:px-8 lg:px-12 xl:px-16 py-12 space-y-16 relative z-20">
        
        <!-- NOW PLAYING -->
        <section class="movie-section relative group/section" x-data="{ 
            scrollLeft() { $refs.slider.scrollBy({ left: -window.innerWidth / 2, behavior: 'smooth' }) }, 
            scrollRight() { $refs.slider.scrollBy({ left: window.innerWidth / 2, behavior: 'smooth' }) } 
        }">
            <div class="flex justify-between items-end mb-6">
                <h2 class="text-xl md:text-2xl font-bold text-white border-l-4 border-brand pl-3">Now Playing</h2>
            </div>
            <button @click="scrollLeft" class="absolute left-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-r-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-l-0">
                <i class='bx bx-chevron-left text-4xl md:text-5xl'></i>
            </button>
            <div x-ref="slider" class="flex overflow-x-auto space-x-4 md:space-x-6 pb-8 pt-4 px-2 -mx-2 snap-x snap-mandatory hide-scrollbar scroll-smooth relative z-20">
                @foreach ($nowPlaying as $movie)
                    {!! $renderCard($movie, 'movie', $genres) !!}
                @endforeach
            </div>
            <button @click="scrollRight" class="absolute right-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-l-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-r-0">
                <i class='bx bx-chevron-right text-4xl md:text-5xl'></i>
            </button>
        </section>

        <!-- TRENDING MOVIES -->
        <section class="movie-section relative group/section" x-data="{ 
            scrollLeft() { $refs.slider.scrollBy({ left: -window.innerWidth / 2, behavior: 'smooth' }) }, 
            scrollRight() { $refs.slider.scrollBy({ left: window.innerWidth / 2, behavior: 'smooth' }) } 
        }">
            <div class="flex justify-between items-end mb-6">
                <h2 class="text-xl md:text-2xl font-bold text-white border-l-4 border-brand pl-3">Trending Movies</h2>
            </div>
            <button @click="scrollLeft" class="absolute left-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-r-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-l-0">
                <i class='bx bx-chevron-left text-4xl md:text-5xl'></i>
            </button>
            <div x-ref="slider" class="flex overflow-x-auto space-x-4 md:space-x-6 pb-8 pt-4 px-2 -mx-2 snap-x snap-mandatory hide-scrollbar scroll-smooth relative z-20">
                @foreach ($popularMovies as $movie)
                    {!! $renderCard($movie, 'movie', $genres) !!}
                @endforeach
            </div>
            <button @click="scrollRight" class="absolute right-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-l-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-r-0">
                <i class='bx bx-chevron-right text-4xl md:text-5xl'></i>
            </button>
        </section>

        <!-- NEW TV SHOWS -->
        <section class="movie-section relative group/section" x-data="{ 
            scrollLeft() { $refs.slider.scrollBy({ left: -window.innerWidth / 2, behavior: 'smooth' }) }, 
            scrollRight() { $refs.slider.scrollBy({ left: window.innerWidth / 2, behavior: 'smooth' }) } 
        }">
            <div class="flex justify-between items-end mb-6">
                <h2 class="text-xl md:text-2xl font-bold text-white border-l-4 border-brand pl-3">New TV Shows</h2>
            </div>
            <button @click="scrollLeft" class="absolute left-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-r-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-l-0">
                <i class='bx bx-chevron-left text-4xl md:text-5xl'></i>
            </button>
            <div x-ref="slider" class="flex overflow-x-auto space-x-4 md:space-x-6 pb-8 pt-4 px-2 -mx-2 snap-x snap-mandatory hide-scrollbar scroll-smooth relative z-20">
                @foreach ($newtv as $tv)
                    {!! $renderCard($tv, 'tv', $genresTv) !!}
                @endforeach
            </div>
            <button @click="scrollRight" class="absolute right-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-l-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-r-0">
                <i class='bx bx-chevron-right text-4xl md:text-5xl'></i>
            </button>
        </section>

        <!-- ANIME -->
        <section class="movie-section relative group/section" x-data="{ 
            scrollLeft() { $refs.slider.scrollBy({ left: -window.innerWidth / 2, behavior: 'smooth' }) }, 
            scrollRight() { $refs.slider.scrollBy({ left: window.innerWidth / 2, behavior: 'smooth' }) } 
        }">
            <div class="flex justify-between items-end mb-6">
                <h2 class="text-xl md:text-2xl font-bold text-white border-l-4 border-brand pl-3">Popular Anime</h2>
            </div>
            <button @click="scrollLeft" class="absolute left-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-r-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-l-0">
                <i class='bx bx-chevron-left text-4xl md:text-5xl'></i>
            </button>
            <div x-ref="slider" class="flex overflow-x-auto space-x-4 md:space-x-6 pb-8 pt-4 px-2 -mx-2 snap-x snap-mandatory hide-scrollbar scroll-smooth relative z-20">
                @foreach ($anime as $ani)
                    {!! $renderCard($ani, 'movie', $genres) !!}
                @endforeach
            </div>
            <button @click="scrollRight" class="absolute right-0 top-[55%] -translate-y-1/2 z-30 bg-black/50 hover:bg-black/80 text-white w-10 md:w-12 h-32 flex items-center justify-center opacity-0 group-hover/section:opacity-100 transition-opacity duration-300 backdrop-blur-sm rounded-l-lg shadow-xl cursor-pointer hidden sm:flex border border-white/5 border-r-0">
                <i class='bx bx-chevron-right text-4xl md:text-5xl'></i>
            </button>
        </section>
        
    </div>

    <style>
        /* Hide scrollbar for Chrome, Safari and Opera */
        .hide-scrollbar::-webkit-scrollbar {
            display: none;
        }
        /* Hide scrollbar for IE, Edge and Firefox */
        .hide-scrollbar {
            -ms-overflow-style: none;  /* IE and Edge */
            scrollbar-width: none;  /* Firefox */
        }
    </style>

    <script>
        document.addEventListener("DOMContentLoaded", () => {
            // Animate each section as it enters the viewport
            gsap.utils.toArray('.movie-section').forEach(section => {
                gsap.to(section.querySelectorAll('.movie-card'), {
                    scrollTrigger: {
                        trigger: section,
                        start: "top 85%", // when the top of the section hits 85% of the viewport
                    },
                    y: 0,
                    opacity: 1,
                    duration: 0.5,
                    stagger: 0.08, // Stagger the appearance of each card
                    ease: "power2.out",
                    // Reset initial state to prevent flash before scrollTrigger fires
                    onStart: function() {
                        gsap.set(section.querySelectorAll('.movie-card'), { y: 40 });
                    }
                });
            });
            
            // Hero section animation
            gsap.from(".hero-content", {
                opacity: 0,
                y: 30,
                duration: 1,
                delay: 0.5,
                ease: "power3.out"
            });
        });
    </script>
</x-indexLay>
