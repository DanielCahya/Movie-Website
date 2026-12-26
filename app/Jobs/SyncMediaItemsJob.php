<?php

namespace App\Jobs;

use App\Models\Media;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class SyncMediaItemsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of times the job may be attempted before failing.
     */
    public int $tries = 3;

    /**
     * Exponential backoff intervals (in seconds) between retries.
     */
    public array $backoff = [10, 30, 60];

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  string  $defaultType  Default media type ('movie' or 'tv') when item lacks media_type
     * @param  bool  $overwrite  When false, uses insertOrIgnore so search stubs never overwrite rich details
     */
    public function __construct(
        public array $items,
        public string $defaultType = 'movie',
        public bool $overwrite = true
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        if (empty($this->items)) {
            return;
        }

        try {
            if (!Schema::hasTable('media')) {
                return;
            }

            $hasPerf = Schema::hasColumn('media', 'vote_average')
                && Schema::hasColumn('media', 'genre_ids');
            $hasDiscovery = Schema::hasColumn('media', 'popularity')
                && Schema::hasColumn('media', 'original_language')
                && Schema::hasColumn('media', 'origin_country');

            $now = now();
            $insertData = [];
            $touchedTypes = [];
            $touchedAnime = false;

            foreach ($this->items as $item) {
                if (!is_array($item) || !isset($item['id']) || (int) $item['id'] <= 0) {
                    continue;
                }

                $mediaType = (string) ($item['media_type'] ?? $this->defaultType);
                if (!in_array($mediaType, ['movie', 'tv'], true)) {
                    $mediaType = $this->defaultType;
                }

                $formattedGenreIds = Media::extractGenreIds($item);
                $voteAvg = isset($item['vote_average']) && is_numeric($item['vote_average'])
                    ? round((float) $item['vote_average'], 1)
                    : null;
                $popularity = isset($item['popularity']) && is_numeric($item['popularity'])
                    ? round((float) $item['popularity'], 3)
                    : 0;
                $originalLanguage = !empty($item['original_language']) && is_string($item['original_language'])
                    ? substr(strtolower(trim($item['original_language'])), 0, 10)
                    : null;
                $originCountry = Media::extractOriginCountry($item);

                $row = [
                    'tmdb_id' => (int) $item['id'],
                    'media_type' => $mediaType,
                    'title' => (string) ($item['title'] ?? $item['name'] ?? 'Unknown'),
                    'poster_path' => $item['poster_path'] ?? null,
                    'data' => json_encode($item),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];

                if ($hasPerf) {
                    $row['vote_average'] = $voteAvg;
                    $row['genre_ids'] = $formattedGenreIds;
                }

                if ($hasDiscovery) {
                    $row['popularity'] = $popularity;
                    $row['original_language'] = $originalLanguage;
                    $row['origin_country'] = $originCountry;
                }

                $insertData[] = $row;
                $touchedTypes[$mediaType] = true;

                if (
                    $formattedGenreIds
                    && str_contains($formattedGenreIds, ',16,')
                    && ($originalLanguage === 'ja' || ($originCountry !== null && str_contains($originCountry, ',JP,')))
                ) {
                    $touchedAnime = true;
                }
            }

            if (empty($insertData)) {
                return;
            }

            if ($this->overwrite && $hasPerf) {
                $updateCols = ['title', 'poster_path', 'vote_average', 'genre_ids', 'updated_at'];
                if ($hasDiscovery) {
                    $updateCols = array_merge($updateCols, ['popularity', 'original_language', 'origin_country']);
                }
                Media::upsert($insertData, ['tmdb_id', 'media_type'], $updateCols);
            } else {
                Media::insertOrIgnore($insertData);
            }

            if ($this->overwrite) {
                foreach (array_keys($touchedTypes) as $type) {
                    Cache::forget("media:items:v2:{$type}:" . md5('||popular|1'));
                    Cache::forget("media:items:v2:{$type}:" . md5('||latest|1'));
                    Cache::forget("media:count:v2:{$type}:" . md5('|'));
                }

                if ($touchedAnime) {
                    Cache::forget('media:items:v2:anime:' . md5('|||popular|1'));
                    Cache::forget('media:items:v2:anime:' . md5('|||latest|1'));
                    Cache::forget('media:count:v2:anime:' . md5('||'));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('SyncMediaItemsJob failed: ' . $e->getMessage());
            throw $e;
        }
    }
}
