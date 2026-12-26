<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Models\MediaComment;
use App\Models\Watchlist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ShowController extends Controller
{
    public function fetchMedia($type, $id)
    {
        // 1. Try to fetch from local MySQL database
        $localMedia = Media::where('tmdb_id', $id)->where('media_type', $type)->first();

        if ($localMedia && $localMedia->data) {
            $data = is_string($localMedia->data) ? json_decode($localMedia->data, true) : $localMedia->data;
            // Verify if local record contains rich details (videos, credits, or similar) AND is fresh (within 7 days)
            $hasRichDetails = !empty($data['videos']) || !empty($data['credits']) || !empty($data['similar']);
            $isFresh = $localMedia->updated_at && $localMedia->updated_at->gt(now()->subDays(7));

            if ($hasRichDetails && $isFresh) {
                // Heal missing performance/discovery columns if null
                if (
                    $localMedia->genre_ids === null
                    || $localMedia->vote_average === null
                    || $localMedia->original_language === null
                    || (float) ($localMedia->popularity ?? 0) === 0.0
                ) {
                    $this->healMediaRecord($localMedia, $data);
                }
                return $data;
            }
        }

        // 2. If not in DB, incomplete stub, or stale: fetch from TMDB with timeout & retry
        $token = config('services.tmdb.token');
        if (empty($token)) {
            // Fallback to local data if token is missing
            if (!empty($localMedia) && !empty($localMedia->data)) {
                return is_string($localMedia->data) ? json_decode($localMedia->data, true) : $localMedia->data;
            }
            return [];
        }

        try {
            $response = Http::withToken($token)
                ->timeout(5)
                ->retry(2, 200)
                ->get("https://api.themoviedb.org/3/{$type}/{$id}?append_to_response=videos,similar");

            if ($response->successful()) {
                $tmdbData = $response->json();

                // 3. Save or update local database using updateOrCreate to prevent duplicate key crashes
                if (!isset($tmdbData['success']) || $tmdbData['success'] !== false) {
                    $this->persistMediaDetails($type, (int) $id, $tmdbData);
                }

                return $tmdbData;
            }

            Log::warning("TMDB fetchMedia returned HTTP {$response->status()} for {$type}/{$id}");
        } catch (\Throwable $e) {
            Log::warning("TMDB fetchMedia exception for {$type}/{$id}: " . $e->getMessage());
        }

        // Fallback to existing local data if TMDB request failed (outage resilience)
        if (!empty($localMedia) && !empty($localMedia->data)) {
            return is_string($localMedia->data) ? json_decode($localMedia->data, true) : $localMedia->data;
        }

        return [];
    }

    /**
     * Persist or update rich TMDB media details, extracting genre_ids, vote_average, popularity, and origin metadata.
     */
    protected function persistMediaDetails(string $type, int $id, array $tmdbData): void
    {
        $formattedGenreIds = Media::extractGenreIds($tmdbData);
        $voteAvg = isset($tmdbData['vote_average']) && is_numeric($tmdbData['vote_average'])
            ? round((float) $tmdbData['vote_average'], 1)
            : null;
        $popularity = isset($tmdbData['popularity']) && is_numeric($tmdbData['popularity'])
            ? round((float) $tmdbData['popularity'], 3)
            : 0;
        $originalLanguage = !empty($tmdbData['original_language']) && is_string($tmdbData['original_language'])
            ? substr(strtolower(trim($tmdbData['original_language'])), 0, 10)
            : null;
        $originCountry = Media::extractOriginCountry($tmdbData);

        $title = $type === 'movie' ? ($tmdbData['title'] ?? '') : ($tmdbData['name'] ?? '');
        if (empty($title)) {
            $title = $tmdbData['title'] ?? $tmdbData['name'] ?? 'Unknown';
        }

        Media::updateOrCreate(
            [
                'tmdb_id' => $id,
                'media_type' => $type,
            ],
            [
                'title' => $title,
                'poster_path' => $tmdbData['poster_path'] ?? null,
                'vote_average' => $voteAvg,
                'popularity' => $popularity,
                'genre_ids' => $formattedGenreIds,
                'original_language' => $originalLanguage,
                'origin_country' => $originCountry,
                'data' => $tmdbData,
            ]
        );

        // Invalidate catalog first-page and count caches so new addition appears immediately
        Cache::forget("media:items:v2:{$type}:" . md5('||popular|1'));
        Cache::forget("media:items:v2:{$type}:" . md5('||latest|1'));
        Cache::forget("media:count:v2:{$type}:" . md5('|'));

        $isJapaneseAnime = $formattedGenreIds
            && str_contains($formattedGenreIds, ',16,')
            && ($originalLanguage === 'ja' || ($originCountry !== null && str_contains($originCountry, ',JP,')));

        if ($isJapaneseAnime) {
            Cache::forget('media:items:v2:anime:' . md5('|||popular|1'));
            Cache::forget('media:items:v2:anime:' . md5('|||latest|1'));
            Cache::forget('media:count:v2:anime:' . md5('||'));
        }
    }

    /**
     * Heal existing media record missing genre_ids, vote_average, popularity, or origin columns without re-fetching from TMDB.
     */
    protected function healMediaRecord(Media $media, array $data): void
    {
        $formattedGenreIds = Media::extractGenreIds($data);
        $voteAvg = isset($data['vote_average']) && is_numeric($data['vote_average'])
            ? round((float) $data['vote_average'], 1)
            : null;
        $popularity = isset($data['popularity']) && is_numeric($data['popularity'])
            ? round((float) $data['popularity'], 3)
            : null;
        $originalLanguage = !empty($data['original_language']) && is_string($data['original_language'])
            ? substr(strtolower(trim($data['original_language'])), 0, 10)
            : null;
        $originCountry = Media::extractOriginCountry($data);

        $updates = [];
        if ($media->genre_ids === null && $formattedGenreIds !== null) {
            $updates['genre_ids'] = $formattedGenreIds;
        }
        if ($media->vote_average === null && $voteAvg !== null) {
            $updates['vote_average'] = $voteAvg;
        }
        if ((float) ($media->popularity ?? 0) === 0.0 && $popularity !== null && $popularity > 0) {
            $updates['popularity'] = $popularity;
        }
        if ($media->original_language === null && $originalLanguage !== null) {
            $updates['original_language'] = $originalLanguage;
        }
        if ($media->origin_country === null && $originCountry !== null) {
            $updates['origin_country'] = $originCountry;
        }

        if (!empty($updates)) {
            $media->update($updates);
        }
    }

    public function watch($type, $id)
    {
        if (!in_array($type, ['movie', 'tv'], true)) {
            abort(404);
        }

        $inWatchlist = false;
        if (Auth::check()) {
            $inWatchlist = Watchlist::where('user_id', Auth::id())
                ->where('media_id', $id)
                ->where('media_type', $type)
                ->exists();
        }

        $comments = MediaComment::with(['user', 'replies.user', 'likes', 'replies.likes'])
            ->where('media_id', $id)
            ->where('media_type', $type)
            ->whereNull('parent_id')
            ->orderBy('created_at', 'desc')
            ->paginate(5);

        return view('details.show', [
            'media' => $this->fetchMedia($type, $id),
            'type' => $type,
            'inWatchlist' => $inWatchlist,
            'comments' => $comments,
        ]);
    }
}
