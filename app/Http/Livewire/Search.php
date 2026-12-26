<?php

namespace App\Http\Livewire;

use App\Jobs\SyncMediaItemsJob;
use App\Models\Media;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class Search extends Component
{
    public $search = '';

    private static ?bool $hasFulltextTitleIndex = null;

    public function render()
    {
        $term = trim((string) $this->search);
        $hasilcari = [];

        if (mb_strlen($term) >= 2) {
            $cacheKey = 'navbar:search:v1:' . md5(mb_strtolower($term));

            if (app()->runningUnitTests()) {
                $hasilcari = $this->performSearch($term);
            } else {
                $cached = Cache::get($cacheKey);
                if (is_array($cached) && !empty($cached)) {
                    $hasilcari = $cached;
                } else {
                    $hasilcari = $this->performSearch($term);
                    if (!empty($hasilcari)) {
                        Cache::put($cacheKey, $hasilcari, now()->addMinutes(30));
                    }
                }
            }
        }

        return view('livewire.search', [
            'hasilcari' => collect($hasilcari)->take(10),
        ]);
    }

    /**
     * Check if the FULLTEXT index on media.title exists (MySQL only).
     */
    protected function hasFulltextTitleIndex(): bool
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
     * Perform fast search locally first, falling back to TMDB API if not found.
     *
     * @param string $term
     * @return array
     */
    protected function performSearch(string $term): array
    {
        $selectCols = ['tmdb_id', 'media_type', 'title', 'poster_path'];

        try {
            // 1. Prefix match (utilizes B-Tree index idx_media_title with sub-millisecond seek)
            $prefixMatches = Media::select($selectCols)
                ->where('title', 'like', $term . '%')
                ->limit(10)
                ->get();

            $totalFound = $prefixMatches->count();

            // 2. Fulltext (MySQL) or substring fallback if prefix match produced fewer than 10 items
            if ($totalFound < 10) {
                $excludeIds = $prefixMatches->pluck('tmdb_id')->toArray();
                $remainingLimit = 10 - $totalFound;

                $secondaryQuery = Media::select($selectCols)
                    ->whereNotIn('tmdb_id', $excludeIds)
                    ->limit($remainingLimit);

                $ftQuery = null;
                if ($this->hasFulltextTitleIndex()) {
                    $cleaned = preg_replace('/[+\-><\(\)~*\"@]+/', ' ', $term) ?? '';
                    $tokens = preg_split('/\s+/', trim($cleaned)) ?: [];
                    $ftTerms = [];
                    foreach ($tokens as $token) {
                        if (mb_strlen($token) >= 3) {
                            $ftTerms[] = '+' . $token . '*';
                        }
                    }
                    $ftQuery = empty($ftTerms) ? null : implode(' ', $ftTerms);
                }

                if ($ftQuery !== null) {
                    $secondaryQuery->whereRaw('MATCH(title) AGAINST(? IN BOOLEAN MODE)', [$ftQuery]);
                } else {
                    $secondaryQuery->where('title', 'like', '%' . $term . '%');
                }

                $substringMatches = $secondaryQuery->get();

                $localResults = $prefixMatches->concat($substringMatches);
            } else {
                $localResults = $prefixMatches;
            }

            if ($localResults->isNotEmpty()) {
                return $localResults->map(function ($media) {
                    return [
                        'id' => (int) $media->tmdb_id,
                        'tmdb_id' => (int) $media->tmdb_id,
                        'media_type' => (string) ($media->media_type ?? 'movie'),
                        'title' => (string) $media->title,
                        'poster_path' => $media->poster_path,
                    ];
                })->values()->toArray();
            }
        } catch (\Throwable $e) {
            Log::warning('Navbar local search error: ' . $e->getMessage());
        }

        // 3. Fallback to TMDB API if local database has no matches
        return $this->fetchFromTmdb($term);
    }

    /**
     * Query TMDB API when local search yields zero matches.
     *
     * @param string $term
     * @return array
     */
    protected function fetchFromTmdb(string $term): array
    {
        $token = config('services.tmdb.token');
        if (empty($token)) {
            return [];
        }

        try {
            $response = Http::timeout(3)
                ->withToken($token)
                ->get('https://api.themoviedb.org/3/search/multi', [
                    'query' => $term,
                    'include_adult' => 'false',
                ]);

            if (!$response->successful()) {
                return [];
            }

            $results = $response->json('results') ?? [];

            // Filter to only movies and TV shows
            $filtered = collect($results)->filter(function ($item) {
                return in_array($item['media_type'] ?? '', ['movie', 'tv']);
            })->values()->take(10);

            $formatted = [];
            $toPersist = [];

            foreach ($filtered as $item) {
                $tmdbId = (int) ($item['id'] ?? 0);
                $mediaType = (string) ($item['media_type'] ?? 'movie');
                $title = (string) ($item['title'] ?? $item['name'] ?? 'Unknown');
                $posterPath = $item['poster_path'] ?? null;

                if ($tmdbId <= 0) {
                    continue;
                }

                $formatted[] = [
                    'id' => $tmdbId,
                    'tmdb_id' => $tmdbId,
                    'media_type' => $mediaType,
                    'title' => $title,
                    'poster_path' => $posterPath,
                ];

                $toPersist[] = $item;
            }

            if (!empty($toPersist)) {
                // Use overwrite=false (insertOrIgnore) so search stubs never overwrite rich details
                SyncMediaItemsJob::dispatch($toPersist, 'movie', false);
            }

            return $formatted;
        } catch (\Throwable $e) {
            Log::warning('Navbar TMDB search fallback error: ' . $e->getMessage());
            return [];
        }
    }
}
