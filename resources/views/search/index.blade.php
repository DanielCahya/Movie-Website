<x-indexLay :title="$searchQuery !== '' ? 'Search: ' . $searchQuery . ' - Galiwe' : 'Search - Galiwe'">
    <div class="w-full px-4 sm:px-8 lg:px-12 xl:px-16 py-10 relative z-20 max-w-7xl mx-auto">
        <!-- Search & Filter Controls Bar -->
        <div class="bg-brand-card/70 backdrop-blur-xl border border-white/10 rounded-2xl p-4 sm:p-5 mb-10 shadow-2xl">
            <form method="GET" action="{{ route('search') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 sm:gap-4 items-center">
                <!-- Search Keyword -->
                <div class="lg:col-span-6 relative">
                    <i class="bx bx-search absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-lg"></i>
                    <input
                        type="search"
                        name="q"
                        value="{{ $searchQuery ?? '' }}"
                        placeholder="Search movies, TV shows, and anime..."
                        class="w-full bg-slate-900/90 border border-slate-700/80 rounded-xl pl-10 pr-4 py-2.5 text-sm text-white placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-brand focus:border-transparent transition-all"
                    >
                </div>

                <!-- Type Filter -->
                <div class="lg:col-span-2 relative">
                    <select
                        name="type"
                        aria-label="Filter by type"
                        class="filter-select w-full appearance-none bg-slate-900/90 border border-slate-700/80 rounded-xl pl-4 pr-10 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-brand transition-all cursor-pointer"
                    >
                        <option value="">All Types</option>
                        <option value="movie" {{ ($selectedType ?? '') === 'movie' ? 'selected' : '' }}>Movies</option>
                        <option value="tv" {{ ($selectedType ?? '') === 'tv' ? 'selected' : '' }}>TV Shows</option>
                    </select>
                    <div class="select-chevron pointer-events-none absolute inset-y-0 right-0 flex items-center pr-4 text-gray-400">
                        <i class="bx bx-chevron-down text-lg"></i>
                    </div>
                </div>

                <!-- Sort Filter -->
                <div class="lg:col-span-2 relative">
                    <select
                        name="sort"
                        aria-label="Sort results"
                        class="filter-select w-full appearance-none bg-slate-900/90 border border-slate-700/80 rounded-xl pl-4 pr-10 py-2.5 text-sm text-white focus:outline-none focus:ring-2 focus:ring-brand transition-all cursor-pointer"
                    >
                        <option value="relevance" {{ ($selectedSort ?? 'relevance') === 'relevance' ? 'selected' : '' }}>Best Match</option>
                        <option value="popular" {{ ($selectedSort ?? '') === 'popular' ? 'selected' : '' }}>Most Popular</option>
                        <option value="rating" {{ ($selectedSort ?? '') === 'rating' ? 'selected' : '' }}>Highest Rated</option>
                        <option value="latest" {{ ($selectedSort ?? '') === 'latest' ? 'selected' : '' }}>Recently Added</option>
                        <option value="title_asc" {{ ($selectedSort ?? '') === 'title_asc' ? 'selected' : '' }}>Title (A - Z)</option>
                        <option value="title_desc" {{ ($selectedSort ?? '') === 'title_desc' ? 'selected' : '' }}>Title (Z - A)</option>
                    </select>
                    <div class="select-chevron pointer-events-none absolute inset-y-0 right-0 flex items-center pr-4 text-gray-400">
                        <i class="bx bx-chevron-down text-lg"></i>
                    </div>
                </div>

                <!-- Actions -->
                <div class="lg:col-span-2 flex items-center gap-2">
                    <button
                        type="submit"
                        class="flex-1 bg-brand hover:bg-cyan-400 text-brand-bg font-bold py-2.5 px-4 rounded-xl text-sm transition-all duration-200 flex items-center justify-center gap-1.5 shadow-md shadow-brand/10"
                    >
                        <i class="bx bx-search text-base"></i> Search
                    </button>
                    @if(!empty($searchQuery) || !empty($selectedType) || ($selectedSort ?? 'relevance') !== 'relevance')
                        <a
                            href="{{ route('search') }}"
                            title="Reset search"
                            class="bg-slate-800 hover:bg-slate-700 text-gray-300 hover:text-white p-2.5 rounded-xl text-sm transition-colors border border-slate-700 flex items-center justify-center"
                        >
                            <i class="bx bx-reset text-lg"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>

        @if($searchQuery === '')
            <div class="bg-brand-card/40 border border-white/5 rounded-2xl p-12 text-center my-8 shadow-xl">
                <div class="w-16 h-16 bg-slate-800 text-brand rounded-full flex items-center justify-center mx-auto mb-4 text-3xl">
                    <i class="bx bx-search"></i>
                </div>
                <h1 class="text-xl font-bold text-white mb-2">Search Galiwe</h1>
                <p class="text-gray-400 text-sm max-w-md mx-auto">
                    Enter a movie, TV show, or anime title above and press Enter to browse all matching results.
                </p>
            </div>
        @elseif($results->count() > 0)
            <div class="flex flex-wrap items-center justify-between gap-2 mb-6">
                <h1 class="text-xl md:text-2xl font-bold text-white border-l-4 border-brand pl-3">
                    Search Results for "{{ $searchQuery }}"
                </h1>
                <span class="text-sm text-gray-400">
                    {{ $results->total() }} {{ $results->total() === 1 ? 'result' : 'results' }} found
                </span>
            </div>

            <div class="spotlight-group grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 xl:grid-cols-6 gap-6 relative z-20">
                @foreach($results as $item)
                    @php
                        $tmdbId = $item->tmdb_id ?? $item->id;
                        $title = $item->title ?? 'Unknown';
                        $poster = $item->poster_path ?? null;
                        $voteAverage = $item->vote_average ?? null;
                        $mediaType = $item->media_type ?? 'movie';
                    @endphp
                    <a wire:navigate.hover href="{{ route('watch', ['type' => $mediaType, 'id' => $tmdbId]) }}" class="spotlight-card block relative cursor-pointer group">
                        <div x-data="{ loaded: false }" class="relative rounded-xl overflow-hidden mb-3 aspect-[2/3] bg-brand-card shadow-lg ring-1 ring-white/5 group-hover:ring-2 group-hover:ring-brand group-focus-visible:ring-2 group-focus-visible:ring-brand transition-all duration-200">
                            <div x-show="!loaded" class="absolute inset-0 bg-gray-800 animate-pulse"></div>
                            @if(!empty($poster))
                                <img
                                    style="view-transition-name: poster-{{ $mediaType }}-{{ $tmdbId }}"
                                    x-init="$el.complete && (loaded = true)"
                                    @load="loaded = true"
                                    :class="loaded ? 'opacity-100' : 'opacity-0'"
                                    src="{{ 'https://image.tmdb.org/t/p/w500/' . ltrim($poster, '/') }}"
                                    alt="{{ $title }}"
                                    class="w-full h-full object-cover transition-all duration-500"
                                    loading="lazy"
                                >
                            @else
                                <div class="w-full h-full flex flex-col items-center justify-center bg-slate-800/90 text-gray-500 p-4 text-center">
                                    <i class="bx {{ $mediaType === 'tv' ? 'bx-tv' : 'bx-film' }} text-4xl mb-2 text-brand/40"></i>
                                    <span class="text-xs line-clamp-2">{{ $title }}</span>
                                </div>
                            @endif

                            <div class="absolute top-2 left-2">
                                <span class="bg-black/75 backdrop-blur-md text-brand text-[10px] font-bold uppercase px-2 py-0.5 rounded-full border border-white/10 shadow-lg">
                                    {{ $mediaType === 'tv' ? 'TV' : 'Movie' }}
                                </span>
                            </div>

                            @if(!empty($voteAverage) && (float)$voteAverage > 0)
                                <div class="absolute top-2 right-2 bg-black/75 backdrop-blur-md text-amber-400 text-xs font-bold px-2 py-0.5 rounded-full flex items-center gap-1 border border-amber-400/20 shadow-lg">
                                    <i class="bx bxs-star text-xs"></i> {{ number_format((float)$voteAverage, 1) }}
                                </div>
                            @endif

                            <div class="absolute inset-0 opacity-0 group-hover:opacity-100 transition-opacity duration-300 flex items-center justify-center pointer-events-none">
                                <i class="bx bx-play-circle text-5xl text-brand drop-shadow-[0_4px_12px_rgba(0,0,0,0.85)]"></i>
                            </div>
                        </div>
                        <h3 class="text-white font-semibold text-sm md:text-base truncate transition-colors group-hover:text-brand" title="{{ $title }}">
                            {{ $title }}
                        </h3>
                    </a>
                @endforeach
            </div>

            <div class="mt-12 flex justify-center">
                {{ $results->links('vendor.pagination.tailwind') }}
            </div>
        @else
            <div class="bg-brand-card/40 border border-white/5 rounded-2xl p-12 text-center my-8 shadow-xl">
                <div class="w-16 h-16 bg-slate-800 text-brand rounded-full flex items-center justify-center mx-auto mb-4 text-3xl">
                    <i class="bx bx-film"></i>
                </div>
                <h1 class="text-xl font-bold text-white mb-2">No results found for "{{ $searchQuery }}"</h1>
                <p class="text-gray-400 text-sm max-w-md mx-auto mb-6">
                    Try checking your spelling or searching with a shorter keyword.
                </p>
                <a href="{{ route('search') }}" class="inline-flex items-center gap-2 bg-brand hover:bg-cyan-400 text-brand-bg font-semibold px-5 py-2.5 rounded-xl transition-colors text-sm">
                    <i class="bx bx-refresh text-lg"></i> Clear Search
                </a>
            </div>
        @endif
    </div>
</x-indexLay>
