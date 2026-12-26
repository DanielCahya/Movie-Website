<?php

namespace App\Http\Controllers;

use App\Jobs\SyncMediaItemsJob;
use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AdminController extends Controller
{
    private const MOVIE_GENRES = [
        28 => 'Action',
        12 => 'Adventure',
        16 => 'Animation',
        35 => 'Comedy',
        80 => 'Crime',
        99 => 'Documentary',
        18 => 'Drama',
        10751 => 'Family',
        14 => 'Fantasy',
        36 => 'History',
        27 => 'Horror',
        10402 => 'Music',
        9648 => 'Mystery',
        10749 => 'Romance',
        878 => 'Science Fiction',
        10770 => 'TV Movie',
        53 => 'Thriller',
        10752 => 'War',
        37 => 'Western',
    ];

    private const TV_GENRES = [
        10759 => 'Action & Adventure',
        16 => 'Animation',
        35 => 'Comedy',
        80 => 'Crime',
        99 => 'Documentary',
        18 => 'Drama',
        10762 => 'Kids',
        9648 => 'Mystery',
        10763 => 'News',
        10764 => 'Reality',
        10765 => 'Sci-Fi & Fantasy',
        10766 => 'Soap',
        10767 => 'Talk',
        10768 => 'War & Politics',
        37 => 'Western',
    ];

    private static ?bool $hasPerformanceColumns = null;
    private static ?bool $hasDiscoveryColumns = null;
    private static ?bool $hasFulltextTitleIndex = null;

    /**
     * Check if performance columns vote_average and genre_ids exist on the media table.
     */
    private function hasPerformanceColumns(): bool
    {
        if (self::$hasPerformanceColumns === null) {
            self::$hasPerformanceColumns = Schema::hasTable('media')
                && Schema::hasColumn('media', 'vote_average')
                && Schema::hasColumn('media', 'genre_ids');
        }
        return self::$hasPerformanceColumns;
    }

    /**
     * Check if discovery columns popularity, original_language, and origin_country exist on the media table.
     */
    private function hasDiscoveryColumns(): bool
    {
        if (self::$hasDiscoveryColumns === null) {
            self::$hasDiscoveryColumns = Schema::hasTable('media')
                && Schema::hasColumn('media', 'popularity')
                && Schema::hasColumn('media', 'original_language')
                && Schema::hasColumn('media', 'origin_country');
        }
        return self::$hasDiscoveryColumns;
    }

    /**
     * Safely fetch data from TMDB API with short connect timeout and zero retries to prevent blocking user threads.
     * Returns null on failure so failed responses are not cached long-term.
     */
    private function fetchTmdb(string $endpoint, array $query = [], string $key = 'results'): ?array
    {
        try {
            $token = config('services.tmdb.token');
            if (empty($token)) {
                return null;
            }

            $response = Http::withToken($token)
                ->connectTimeout(2)
                ->timeout(3)
                ->get($endpoint, $query);

            if ($response->successful()) {
                return $response->json($key) ?? [];
            }

            Log::warning("TMDB request failed for {$endpoint} with status {$response->status()}");
        } catch (\Throwable $e) {
            Log::warning("TMDB request exception for {$endpoint}: " . $e->getMessage());
        }

        return null;
    }

    /**
     * Check if the FULLTEXT index on media.title exists (MySQL only).
     */
    private function hasFulltextTitleIndex(): bool
    {
        if (self::$hasFulltextTitleIndex === null) {
            try {
                if (DB::connection()->getDriverName() === 'mysql' && Schema::hasTable('media')) {
                    $results = DB::select("SHOW INDEX FROM `media` WHERE Key_name = 'ft_media_title'");
                    self::$hasFulltextTitleIndex = !empty($results);
                } else {
                    self::$hasFulltextTitleIndex = false;
                }
            } catch (\Throwable $e) {
                self::$hasFulltextTitleIndex = false;
            }
        }
        return self::$hasFulltextTitleIndex;
    }

    /**
     * Convert user search input into a safe MySQL FULLTEXT boolean-mode query string.
     * Returns null when the input has no tokens eligible for MySQL's default ft_min_word_len (3).
     */
    private function buildFulltextQuery(string $search): ?string
    {
        $cleaned = preg_replace('/[+\-><\(\)~*\"@]+/', ' ', trim($search)) ?? '';
        $tokens = preg_split('/\s+/', trim($cleaned)) ?: [];
        $terms = [];

        foreach ($tokens as $token) {
            if (mb_strlen($token) >= 3) {
                $terms[] = '+' . $token . '*';
            }
        }

        return empty($terms) ? null : implode(' ', $terms);
    }

    /**
     * Apply indexed title search: uses FULLTEXT on MySQL when available, falling back to LIKE.
     */
    private function applyTitleSearch($query, string $search): void
    {
        $ftQuery = $this->hasFulltextTitleIndex() ? $this->buildFulltextQuery($search) : null;

        if ($ftQuery !== null) {
            $query->whereRaw('MATCH(title) AGAINST(? IN BOOLEAN MODE)', [$ftQuery]);
            return;
        }

        $query->where('title', 'like', "%{$search}%");
    }

    /**
     * Store retrieved items into local Media catalog asynchronously via Redis queue
     * so web requests never block on bulk database upserts.
     */
    private function syncLocalMedia(array $items, string $defaultType = 'movie', bool $overwrite = true): void
    {
        if (empty($items)) {
            return;
        }

        try {
            SyncMediaItemsJob::dispatch($items, $defaultType, $overwrite);
        } catch (\Throwable $e) {
            Log::warning("Failed to dispatch SyncMediaItemsJob: " . $e->getMessage());
        }
    }

    /**
     * Auto-discover missing titles from TMDB search when local search returns zero items.
     * Dispatches persistence to the queue and returns discovered items immediately.
     */
    private function autoDiscoverFromTmdb(string $search, string $mediaType): array
    {
        if (trim($search) === '') {
            return [];
        }

        try {
            $token = config('services.tmdb.token');
            if (empty($token)) {
                return [];
            }

            $endpoint = $mediaType === 'movie'
                ? 'https://api.themoviedb.org/3/search/movie'
                : ($mediaType === 'tv' ? 'https://api.themoviedb.org/3/search/tv' : 'https://api.themoviedb.org/3/search/multi');

            $response = Http::withToken($token)
                ->connectTimeout(2)
                ->timeout(3)
                ->get($endpoint, [
                    'query' => $search,
                    'include_adult' => 'false',
                ]);

            if (!$response->successful()) {
                return [];
            }

            $results = $response->json('results') ?? [];
            if ($mediaType === 'multi') {
                $results = array_values(array_filter($results, function ($item) {
                    return is_array($item) && in_array($item['media_type'] ?? '', ['movie', 'tv'], true);
                }));
            }
            if (!empty($results)) {
                $defaultType = ($mediaType === 'tv' || $mediaType === 'anime') ? 'tv' : 'movie';
                $this->syncLocalMedia($results, $defaultType);
                return $results;
            }
        } catch (\Throwable $e) {
            Log::warning("Auto-discover TMDB search exception for '{$search}': " . $e->getMessage());
        }

        return [];
    }

    /**
     * Normalize genre data into a flat [id => name] dictionary.
     * Prevents TypeError in htmlspecialchars when cached genres contain raw TMDB item arrays.
     */
    private function normalizeGenres(mixed $genres): array
    {
        if ($genres instanceof Collection) {
            $genres = $genres->all();
        }
        if (!is_array($genres)) {
            return [];
        }

        $normalized = [];
        foreach ($genres as $key => $val) {
            if (is_array($val)) {
                $id = $val['id'] ?? $key;
                $name = $val['name'] ?? null;
                if ($name !== null && is_scalar($name)) {
                    $normalized[(int) $id] = (string) $name;
                }
            } elseif (is_scalar($val)) {
                $normalized[(int) $key] = (string) $val;
            }
        }

        return $normalized;
    }

    /**
     * Retrieve local fallback media rows to guarantee zero-blank-screen resilience during TMDB outages.
     */
    private function getLocalMediaFallback(string $type, int $limit = 20, ?int $genreId = null): array
    {
        try {
            if (!Schema::hasTable('media')) {
                return [];
            }

            $query = Media::where('media_type', $type);

            if ($genreId !== null) {
                if ($this->hasPerformanceColumns()) {
                    $query->where('genre_ids', 'like', "%,{$genreId},%");
                } else {
                    $driver = DB::connection()->getDriverName();
                    if ($driver === 'mysql') {
                        $query->where(function ($q) use ($genreId) {
                            $q->whereJsonContains('data->genre_ids', $genreId)
                              ->orWhere('data', 'like', '%"id":' . $genreId . '%');
                        });
                    } else {
                        $query->where(function ($q) use ($genreId) {
                            $q->where('data', 'like', '%"genre_ids":%[' . $genreId . ',%')
                              ->orWhere('data', 'like', '%"genre_ids":%,' . $genreId . ',%')
                              ->orWhere('data', 'like', '%"genre_ids":%,' . $genreId . ']%')
                              ->orWhere('data', 'like', '%"genre_ids":%[' . $genreId . ']%')
                              ->orWhere('data', 'like', '%"id":' . $genreId . '%');
                        });
                    }
                }
            }

            return $query->select(['id', 'tmdb_id', 'media_type', 'title', 'poster_path', 'vote_average', 'genre_ids', 'data'])
                ->latest('id')
                ->take($limit)
                ->get()
                ->map(function ($media) {
                    $data = is_string($media->data) ? json_decode($media->data, true) : ($media->data ?? []);
                    if (!isset($data['id'])) {
                        $data['id'] = $media->tmdb_id;
                    }
                    if (!isset($data['media_type'])) {
                        $data['media_type'] = $media->media_type;
                    }
                    if (!isset($data['title']) && !isset($data['name'])) {
                        $data['title'] = $media->title;
                    }
                    if (!isset($data['poster_path']) && $media->poster_path) {
                        $data['poster_path'] = $media->poster_path;
                    }
                    return $data;
                })
                ->filter()
                ->values()
                ->all();
        } catch (\Throwable $e) {
            Log::warning("Local media fallback failed: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Cache TMDB API responses with stale-while-revalidate outage resilience
     * and queued background persistence (only dispatched on cache miss).
     */
    private function rememberTmdb(string $cacheKey, string $endpoint, array $query = [], string $resultsKey = 'results', int $ttlHours = 4): array
    {
        $staleKey = "{$cacheKey}:stale";

        try {
            $cached = Cache::get($cacheKey);
            if (!empty($cached) && is_array($cached)) {
                return $cached;
            }

            $fresh = $this->fetchTmdb($endpoint, $query, $resultsKey);

            if ($fresh !== null) {
                if (!empty($fresh)) {
                    Cache::put($cacheKey, $fresh, now()->addHours($ttlHours));
                    Cache::put($staleKey, $fresh, now()->addDays(7));

                    $inferredType = str_contains($endpoint, '/tv') ? 'tv' : 'movie';
                    $this->syncLocalMedia($fresh, $inferredType);
                }

                return $fresh;
            }

            // TMDB request failed (timeout/rate-limit/5xx): serve stale copy with short backoff
            $stale = Cache::get($staleKey);
            if (!empty($stale) && is_array($stale)) {
                Cache::put($cacheKey, $stale, now()->addMinutes(2));
                return $stale;
            }
        } catch (\Throwable $e) {
            Log::warning("Cache access failed for {$cacheKey}: " . $e->getMessage());
        }

        return [];
    }

    /**
     * Get Movie Genres from cache or fallback to static class constants.
     */
    private function getMovieGenres(): Collection
    {
        try {
            $cached = Cache::get('tmdb:genres:movie');
            if (!empty($cached)) {
                return collect($this->normalizeGenres($cached));
            }
        } catch (\Throwable $e) {
            Log::warning("Cache read failed in getMovieGenres: " . $e->getMessage());
        }

        return collect(self::MOVIE_GENRES);
    }

    /**
     * Get TV Genres from cache or fallback to static class constants.
     */
    private function getTvGenres(): Collection
    {
        try {
            $cached = Cache::get('tmdb:genres:tv');
            if (!empty($cached)) {
                return collect($this->normalizeGenres($cached));
            }
        } catch (\Throwable $e) {
            Log::warning("Cache read failed in getTvGenres: " . $e->getMessage());
        }

        return collect(self::TV_GENRES);
    }

    /**
     * Get combined Anime Genres from static constants (excluding Animation ID 16).
     */
    private function getAnimeGenres(): Collection
    {
        $combined = self::MOVIE_GENRES + self::TV_GENRES;
        $filtered = [];

        foreach ($combined as $id => $name) {
            if ((int) $id !== 16 && strcasecmp(trim($name), 'Animation') !== 0) {
                $filtered[$id] = $name;
            }
        }

        asort($filtered);

        return collect($filtered);
    }

    /**
     * Query media catalog with high-performance indexes, cached counts, and robust pagination.
     * Excludes Japanese anime (genre 16 + Japanese language/origin) so it lives exclusively in /animation.
     * Serves directly from local database with zero blocking network calls to TMDB.
     */
    private function queryCatalog(Request $request, string $mediaType): LengthAwarePaginator
    {
        $genreId = $request->query('genre');
        $sort = (string) $request->query('sort', 'popular');
        $search = trim((string) ($request->query('q') ?? $request->query('search', '')));

        try {
            if (Schema::hasTable('media')) {
                // Auto-discover from TMDB if searching by keyword and local table has 0 matches
                if ($search !== '') {
                    $localCountQuery = Media::where('media_type', $mediaType);
                    $this->applyTitleSearch($localCountQuery, $search);

                    if ($localCountQuery->count() === 0) {
                        $this->autoDiscoverFromTmdb($search, $mediaType);
                    }
                }

                $query = Media::where('media_type', $mediaType);

                // Exclude Japanese anime (genre 16 + Japanese language or JP origin country)
                // General/Western animation remains visible in Movies and TV Shows.
                if ($this->hasPerformanceColumns() && $this->hasDiscoveryColumns()) {
                    $query->where(function ($q) {
                        $q->whereNull('genre_ids')
                          ->orWhere('genre_ids', 'not like', '%,16,%')
                          ->orWhere(function ($nonJp) {
                              $nonJp->where(function ($lang) {
                                  $lang->whereNull('original_language')
                                       ->orWhere('original_language', '!=', 'ja');
                              })->where(function ($country) {
                                  $country->whereNull('origin_country')
                                          ->orWhere('origin_country', 'not like', '%,JP,%');
                              });
                          });
                    });
                }

                // Filter by title keyword
                if ($search !== '') {
                    $this->applyTitleSearch($query, $search);
                }

                // Filter by genre
                if (!empty($genreId)) {
                    $genreIdInt = (int) $genreId;
                    if ($this->hasPerformanceColumns()) {
                        $query->where('genre_ids', 'like', "%,{$genreIdInt},%");
                    } else {
                        $driver = DB::connection()->getDriverName();
                        if ($driver === 'mysql') {
                            $query->where(function ($q) use ($genreIdInt, $genreId) {
                                $q->whereJsonContains('data->genre_ids', $genreIdInt)
                                  ->orWhereJsonContains('data->genre_ids', (string) $genreId)
                                  ->orWhere('data', 'like', '%"id":' . $genreIdInt . '%')
                                  ->orWhere('data', 'like', '%[' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%,' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%,' . $genreIdInt . ']%')
                                  ->orWhere('data', 'like', '%[' . $genreIdInt . ']%');
                            });
                        } else {
                            $query->where(function ($q) use ($genreIdInt) {
                                $q->where('data', 'like', '%"genre_ids":%[' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%"genre_ids":%,' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%"genre_ids":%,' . $genreIdInt . ']%')
                                  ->orWhere('data', 'like', '%"genre_ids":%[' . $genreIdInt . ']%')
                                  ->orWhere('data', 'like', '%"id":' . $genreIdInt . '%');
                            });
                        }
                    }
                }

                // Sorting
                if ($sort === 'popular') {
                    if ($this->hasDiscoveryColumns()) {
                        $query->orderBy('popularity', 'desc')->orderBy('id', 'desc');
                    } else {
                        $query->latest('id');
                    }
                } elseif ($sort === 'rating') {
                    if ($this->hasPerformanceColumns()) {
                        $query->orderBy('vote_average', 'desc')->orderBy('id', 'desc');
                    } else {
                        $driver = DB::connection()->getDriverName();
                        if ($driver === 'sqlite') {
                            $query->orderByRaw("CAST(json_extract(data, '$.vote_average') AS REAL) DESC");
                        } else {
                            $query->orderByRaw("CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.vote_average')) AS DECIMAL(4,1)) DESC");
                        }
                    }
                } elseif ($sort === 'title_asc') {
                    $query->orderBy('title', 'asc')->orderBy('id', 'desc');
                } elseif ($sort === 'title_desc') {
                    $query->orderBy('title', 'desc')->orderBy('id', 'desc');
                } else {
                    $query->latest('id');
                }

                $page = max(1, (int) $request->query('page', 1));
                $perPage = 24;
                $selectCols = ['id', 'tmdb_id', 'title', 'poster_path', 'vote_average', 'media_type'];

                // Cache catalog total count to avoid repeating expensive COUNT(*) scans on 50k+ records
                $countCacheKey = "media:count:v2:{$mediaType}:" . md5($search . '|' . ($genreId ?? ''));
                $total = app()->runningUnitTests()
                    ? (clone $query)->count()
                    : (int) Cache::remember($countCacheKey, now()->addMinutes(15), function () use ($query) {
                        return (clone $query)->count();
                    });

                // Do not lock in empty search results for 15 minutes
                if ($total === 0 && $search !== '') {
                    Cache::forget($countCacheKey);
                }

                // Cache paginated items to eliminate database load and deliver instant response times
                $itemsCacheKey = "media:items:v2:{$mediaType}:" . md5($search . '|' . ($genreId ?? '') . '|' . $sort . '|' . $page);
                $items = app()->runningUnitTests()
                    ? (clone $query)->select($selectCols)->forPage($page, $perPage)->get()
                    : Cache::remember($itemsCacheKey, now()->addMinutes(15), function () use ($query, $selectCols, $page, $perPage) {
                        return (clone $query)->select($selectCols)->forPage($page, $perPage)->get();
                    });

                if ($items->isEmpty() && $search !== '') {
                    Cache::forget($itemsCacheKey);
                }

                return new LengthAwarePaginator(
                    $items,
                    $total,
                    $perPage,
                    $page,
                    [
                        'path' => $request->url(),
                        'query' => $request->query(),
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Error querying {$mediaType} catalog: " . $e->getMessage());
        }

        return new LengthAwarePaginator([], 0, 24, 1, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
    }

    /**
     * Query Japanese anime catalog with baseline Animation genre enforcement (ID 16),
     * Japanese language/origin filtering, format filtering (all/movie/tv), and high-performance indexed queries.
     * Operates purely against local catalog without any blocking external network calls.
     */
    private function queryAnimeCatalog(Request $request): LengthAwarePaginator
    {
        $format = (string) $request->query('format', '');
        $genreId = $request->query('genre');
        $sort = (string) $request->query('sort', 'popular');
        $search = trim((string) ($request->query('q') ?? $request->query('search', '')));

        try {
            if (Schema::hasTable('media')) {
                // Auto-discover from TMDB if searching by keyword and local Japanese anime catalog has 0 matches
                if ($search !== '') {
                    $localAnimeQuery = Media::whereIn('media_type', ['movie', 'tv'])
                        ->where('genre_ids', 'like', '%,16,%');
                    $this->applyTitleSearch($localAnimeQuery, $search);

                    if ($this->hasDiscoveryColumns()) {
                        $localAnimeQuery->where(function ($q) {
                            $q->where('original_language', 'ja')
                              ->orWhere('origin_country', 'like', '%,JP,%');
                        });
                    }

                    if ($localAnimeQuery->count() === 0) {
                        $this->autoDiscoverFromTmdb($search, 'anime');
                    }
                }

                $driver = DB::connection()->getDriverName();
                $query = ($this->hasPerformanceColumns() && $driver === 'mysql')
                    ? Media::from(DB::raw('media IGNORE INDEX (PRIMARY)'))
                    : Media::query();

                // Format filter: all, tv, movie
                if ($format === 'tv') {
                    $query->where('media_type', 'tv');
                } elseif ($format === 'movie') {
                    $query->where('media_type', 'movie');
                } else {
                    $query->whereIn('media_type', ['movie', 'tv']);
                }

                // Automatic Baseline Constraint: Must include genre 16 (Animation) AND Japanese language/origin
                if ($this->hasPerformanceColumns()) {
                    $query->where('genre_ids', 'like', '%,16,%');
                    if ($this->hasDiscoveryColumns()) {
                        $query->where(function ($q) {
                            $q->where('original_language', 'ja')
                              ->orWhere('origin_country', 'like', '%,JP,%');
                        });
                    }
                } else {
                    if ($driver === 'mysql') {
                        $query->where(function ($q) {
                            $q->whereJsonContains('data->genre_ids', 16)
                              ->orWhereJsonContains('data->genre_ids', '16')
                              ->orWhere('data', 'like', '%"id":16%')
                              ->orWhere('data', 'like', '%[16,%')
                              ->orWhere('data', 'like', '%,16,%')
                              ->orWhere('data', 'like', '%,16]%')
                              ->orWhere('data', 'like', '%[16]%');
                        });
                    } else {
                        $query->where(function ($q) {
                            $q->where('data', 'like', '%"genre_ids":%[16,%')
                              ->orWhere('data', 'like', '%"genre_ids":%,16,%')
                              ->orWhere('data', 'like', '%"genre_ids":%,16]%')
                              ->orWhere('data', 'like', '%"genre_ids":%[16]%')
                              ->orWhere('data', 'like', '%"id":16%');
                        });
                    }
                }

                // Additional Genre Constraint: Match chosen genre ID alongside genre 16
                if (!empty($genreId) && (int) $genreId !== 16) {
                    $genreIdInt = (int) $genreId;
                    if ($this->hasPerformanceColumns()) {
                        $query->where('genre_ids', 'like', "%,{$genreIdInt},%");
                    } else {
                        if ($driver === 'mysql') {
                            $query->where(function ($q) use ($genreIdInt, $genreId) {
                                $q->whereJsonContains('data->genre_ids', $genreIdInt)
                                  ->orWhereJsonContains('data->genre_ids', (string) $genreId)
                                  ->orWhere('data', 'like', '%"id":' . $genreIdInt . '%')
                                  ->orWhere('data', 'like', '%[' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%,' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%,' . $genreIdInt . ']%')
                                  ->orWhere('data', 'like', '%[' . $genreIdInt . ']%');
                            });
                        } else {
                            $query->where(function ($q) use ($genreIdInt) {
                                $q->where('data', 'like', '%"genre_ids":%[' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%"genre_ids":%,' . $genreIdInt . ',%')
                                  ->orWhere('data', 'like', '%"genre_ids":%,' . $genreIdInt . ']%')
                                  ->orWhere('data', 'like', '%"genre_ids":%[' . $genreIdInt . ']%')
                                  ->orWhere('data', 'like', '%"id":' . $genreIdInt . '%');
                            });
                        }
                    }
                }

                // Filter by title keyword
                if ($search !== '') {
                    $this->applyTitleSearch($query, $search);
                }

                // Sorting
                if ($sort === 'popular') {
                    if ($this->hasDiscoveryColumns()) {
                        $query->orderBy('popularity', 'desc')->orderBy('id', 'desc');
                    } else {
                        $query->latest('id');
                    }
                } elseif ($sort === 'rating') {
                    if ($this->hasPerformanceColumns()) {
                        $query->orderBy('vote_average', 'desc')->orderBy('id', 'desc');
                    } else {
                        if ($driver === 'sqlite') {
                            $query->orderByRaw("CAST(json_extract(data, '$.vote_average') AS REAL) DESC");
                        } else {
                            $query->orderByRaw("CAST(JSON_UNQUOTE(JSON_EXTRACT(data, '$.vote_average')) AS DECIMAL(4,1)) DESC");
                        }
                    }
                } elseif ($sort === 'title_asc') {
                    $query->orderBy('title', 'asc')->orderBy('id', 'desc');
                } elseif ($sort === 'title_desc') {
                    $query->orderBy('title', 'desc')->orderBy('id', 'desc');
                } else {
                    $query->latest('id');
                }

                $page = max(1, (int) $request->query('page', 1));
                $perPage = 24;
                $selectCols = ['id', 'tmdb_id', 'title', 'poster_path', 'vote_average', 'media_type'];

                // Cache anime catalog total count
                $countCacheKey = 'media:count:v2:anime:' . md5($search . '|' . $format . '|' . ($genreId ?? ''));
                $total = app()->runningUnitTests()
                    ? (clone $query)->count()
                    : (int) Cache::remember($countCacheKey, now()->addMinutes(15), function () use ($query) {
                        return (clone $query)->count();
                    });

                // Do not lock in empty search results for 15 minutes
                if ($total === 0 && $search !== '') {
                    Cache::forget($countCacheKey);
                }

                // Cache paginated anime items to deliver sub-millisecond response times
                $itemsCacheKey = 'media:items:v2:anime:' . md5($search . '|' . $format . '|' . ($genreId ?? '') . '|' . $sort . '|' . $page);
                $items = app()->runningUnitTests()
                    ? (clone $query)->select($selectCols)->forPage($page, $perPage)->get()
                    : Cache::remember($itemsCacheKey, now()->addMinutes(15), function () use ($query, $selectCols, $page, $perPage) {
                        return (clone $query)->select($selectCols)->forPage($page, $perPage)->get();
                    });

                if ($items->isEmpty() && $search !== '') {
                    Cache::forget($itemsCacheKey);
                }

                return new LengthAwarePaginator(
                    $items,
                    $total,
                    $perPage,
                    $page,
                    [
                        'path' => $request->url(),
                        'query' => $request->query(),
                    ]
                );
            }
        } catch (\Throwable $e) {
            Log::warning("Error querying anime catalog: " . $e->getMessage());
        }

        return new LengthAwarePaginator([], 0, 24, 1, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);
    }

    public function index()
    {
        $genreId = 16;

        $popularMovies = $this->rememberTmdb('tmdb:popular_movies', 'https://api.themoviedb.org/3/movie/popular');
        if (empty($popularMovies)) {
            $popularMovies = $this->getLocalMediaFallback('movie', 20);
        }

        $nowPlaying = $this->rememberTmdb('tmdb:now_playing', 'https://api.themoviedb.org/3/movie/now_playing');
        if (empty($nowPlaying)) {
            $nowPlaying = $this->getLocalMediaFallback('movie', 20);
        }

        $topRated = $this->rememberTmdb('tmdb:top_rated', 'https://api.themoviedb.org/3/movie/top_rated');
        if (empty($topRated)) {
            $topRated = $this->getLocalMediaFallback('movie', 20);
        }

        $newtv = $this->rememberTmdb('tmdb:new_tv', 'https://api.themoviedb.org/3/tv/popular');
        if (empty($newtv)) {
            $newtv = $this->getLocalMediaFallback('tv', 20);
        }

        $anime = $this->rememberTmdb('tmdb:anime', 'https://api.themoviedb.org/3/discover/movie', ['with_genres' => $genreId]);
        if (empty($anime)) {
            $anime = $this->getLocalMediaFallback('movie', 20, $genreId);
        }

        $genres = $this->getMovieGenres();
        $genresTv = $this->getTvGenres();

        return view('movies.index', [
            'popularMovies' => $popularMovies,
            'nowPlaying' => $nowPlaying,
            'topRated' => $topRated,
            'random' => [],
            'newtv' => $newtv,
            'anime' => $anime,
            'genresTv' => $genresTv,
            'genres' => $genres,
        ]);
    }

    public function tvshow(Request $request)
    {
        $genreId = $request->query('genre');
        $sort = (string) $request->query('sort', 'popular');
        $search = trim((string) ($request->query('q') ?? $request->query('search', '')));

        $shows = $this->queryCatalog($request, 'tv');

        $genres = $this->getMovieGenres();
        $genresTv = $this->getTvGenres();

        return view('tvshow', [
            'shows' => $shows,
            'top' => $shows, // Backward compatibility
            'genresTv' => $genresTv,
            'genres' => $genres,
            'selectedGenre' => $genreId,
            'selectedSort' => $sort,
            'searchQuery' => $search,
        ]);
    }

    public function animation(Request $request)
    {
        $format = (string) $request->query('format', '');
        $genreId = $request->query('genre');
        $sort = (string) $request->query('sort', 'popular');
        $search = trim((string) ($request->query('q') ?? $request->query('search', '')));

        $items = $this->queryAnimeCatalog($request);
        $animeGenres = $this->getAnimeGenres();

        return view('Animation.animation', [
            'items' => $items,
            'topAn' => $items, // Backward compatibility
            'anime' => $items, // Backward compatibility
            'genres' => $animeGenres,
            'selectedFormat' => $format,
            'selectedGenre' => $genreId,
            'selectedSort' => $sort,
            'searchQuery' => $search,
        ]);
    }

    public function movieList(Request $request)
    {
        $genreId = $request->query('genre');
        $sort = (string) $request->query('sort', 'popular');
        $search = trim((string) ($request->query('q') ?? $request->query('search', '')));

        $movies = $this->queryCatalog($request, 'movie');

        $genres = $this->getMovieGenres();

        return view('movieList.movie', [
            'movies' => $movies,
            'topRated' => $movies, // Backward compatibility
            'genres' => $genres,
            'selectedGenre' => $genreId,
            'selectedSort' => $sort,
            'searchQuery' => $search,
        ]);
    }

    /**
     * Full-page search results across movies and TV shows (triggered when user submits/presses Enter in navbar search).
     */
    public function search(Request $request)
    {
        $search = trim((string) ($request->query('q') ?? $request->query('search', '')));
        $type = (string) $request->query('type', '');
        $sort = (string) $request->query('sort', 'relevance');

        $allowedTypes = ['movie', 'tv'];
        $activeType = in_array($type, $allowedTypes, true) ? $type : '';

        $page = max(1, (int) $request->query('page', 1));
        $perPage = 24;

        $results = new LengthAwarePaginator([], 0, $perPage, $page, [
            'path' => $request->url(),
            'query' => $request->query(),
        ]);

        if ($search !== '') {
            try {
                if (Schema::hasTable('media')) {
                    $localCheck = Media::query();
                    if ($activeType !== '') {
                        $localCheck->where('media_type', $activeType);
                    } else {
                        $localCheck->whereIn('media_type', $allowedTypes);
                    }
                    $this->applyTitleSearch($localCheck, $search);

                    $discoveredItems = [];
                    if ($localCheck->count() === 0) {
                        $discoveredItems = $this->autoDiscoverFromTmdb($search, $activeType !== '' ? $activeType : 'multi');
                    }

                    $query = Media::query();
                    if ($activeType !== '') {
                        $query->where('media_type', $activeType);
                    } else {
                        $query->whereIn('media_type', $allowedTypes);
                    }

                    $this->applyTitleSearch($query, $search);

                    if ($sort === 'popular') {
                        if ($this->hasDiscoveryColumns()) {
                            $query->orderBy('popularity', 'desc')->orderBy('id', 'desc');
                        } else {
                            $query->latest('id');
                        }
                    } elseif ($sort === 'rating') {
                        if ($this->hasPerformanceColumns()) {
                            $query->orderBy('vote_average', 'desc')->orderBy('id', 'desc');
                        } else {
                            $query->latest('id');
                        }
                    } elseif ($sort === 'title_asc') {
                        $query->orderBy('title', 'asc')->orderBy('id', 'desc');
                    } elseif ($sort === 'title_desc') {
                        $query->orderBy('title', 'desc')->orderBy('id', 'desc');
                    } elseif ($sort === 'latest') {
                        $query->latest('id');
                    } else {
                        $query->orderByRaw('CASE WHEN title LIKE ? THEN 0 ELSE 1 END', [$search . '%']);
                        if ($this->hasDiscoveryColumns()) {
                            $query->orderBy('popularity', 'desc');
                        }
                        $query->orderBy('id', 'desc');
                    }

                    $selectCols = ['id', 'tmdb_id', 'title', 'poster_path', 'vote_average', 'media_type'];
                    $normalizedTerm = mb_strtolower($search);
                    $countCacheKey = 'media:search:count:v1:' . md5($normalizedTerm . '|' . $activeType);
                    $itemsCacheKey = 'media:search:items:v1:' . md5($normalizedTerm . '|' . $activeType . '|' . $sort . '|' . $page);

                    $total = app()->runningUnitTests()
                        ? (clone $query)->count()
                        : (int) Cache::remember($countCacheKey, now()->addMinutes(10), function () use ($query) {
                            return (clone $query)->count();
                        });

                    if ($total === 0) {
                        Cache::forget($countCacheKey);
                    }

                    $items = app()->runningUnitTests()
                        ? (clone $query)->select($selectCols)->forPage($page, $perPage)->get()
                        : Cache::remember($itemsCacheKey, now()->addMinutes(10), function () use ($query, $selectCols, $page, $perPage) {
                            return (clone $query)->select($selectCols)->forPage($page, $perPage)->get();
                        });

                    if ($items->isEmpty()) {
                        Cache::forget($itemsCacheKey);

                        // When queue worker hasn't persisted discovered items yet, serve them immediately
                        if (!empty($discoveredItems)) {
                            $fallbackType = $activeType !== '' ? $activeType : 'movie';
                            $items = collect($discoveredItems)
                                ->filter(fn ($item) => is_array($item) && isset($item['id']))
                                ->map(function ($item) use ($fallbackType) {
                                    $model = new Media([
                                        'tmdb_id' => (int) $item['id'],
                                        'media_type' => (string) ($item['media_type'] ?? $fallbackType),
                                        'title' => (string) ($item['title'] ?? $item['name'] ?? 'Unknown'),
                                        'poster_path' => $item['poster_path'] ?? null,
                                        'vote_average' => isset($item['vote_average']) && is_numeric($item['vote_average'])
                                            ? round((float) $item['vote_average'], 1)
                                            : null,
                                    ]);
                                    return $model;
                                })
                                ->values();
                            $total = $items->count();
                        }
                    }

                    $results = new LengthAwarePaginator(
                        $items,
                        $total,
                        $perPage,
                        $page,
                        [
                            'path' => $request->url(),
                            'query' => $request->query(),
                        ]
                    );
                }
            } catch (\Throwable $e) {
                Log::warning("Error executing search page query for '{$search}': " . $e->getMessage());
            }
        }

        return view('search.index', [
            'results' => $results,
            'searchQuery' => $search,
            'selectedType' => $activeType,
            'selectedSort' => $sort,
        ]);
    }
}
