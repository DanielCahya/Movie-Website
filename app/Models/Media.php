<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\Media
 *
 * @property int $id
 * @property int $tmdb_id
 * @property string $media_type
 * @property string $title
 * @property string|null $poster_path
 * @property float|null $vote_average
 * @property float $popularity
 * @property string|null $genre_ids
 * @property string|null $original_language
 * @property string|null $origin_country
 * @property array|null $data
 * @property string|null $name
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Media extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'data' => 'array',
        'vote_average' => 'float',
        'popularity' => 'float',
    ];

    /**
     * Format TMDB origin_country / production_countries into a comma-wrapped string like ",JP,".
     */
    public static function extractOriginCountry(array $data): ?string
    {
        $codes = [];

        if (!empty($data['origin_country']) && is_array($data['origin_country'])) {
            foreach ($data['origin_country'] as $code) {
                if (is_string($code) && trim($code) !== '') {
                    $codes[] = strtoupper(trim($code));
                }
            }
        }

        if (empty($codes) && !empty($data['production_countries']) && is_array($data['production_countries'])) {
            foreach ($data['production_countries'] as $country) {
                if (is_array($country) && !empty($country['iso_3166_1']) && is_string($country['iso_3166_1'])) {
                    $codes[] = strtoupper(trim($country['iso_3166_1']));
                }
            }
        }

        if (empty($codes)) {
            return null;
        }

        $formatted = ',' . implode(',', array_values(array_unique($codes))) . ',';
        return substr($formatted, 0, 50);
    }

    /**
     * Format TMDB genre_ids / genres into a comma-wrapped string like ",16,28,".
     */
    public static function extractGenreIds(array $data): ?string
    {
        $ids = [];

        if (!empty($data['genre_ids']) && is_array($data['genre_ids'])) {
            foreach ($data['genre_ids'] as $id) {
                if (is_numeric($id)) {
                    $ids[] = (int) $id;
                }
            }
        }

        if (empty($ids) && !empty($data['genres']) && is_array($data['genres'])) {
            foreach ($data['genres'] as $genre) {
                if (is_array($genre) && isset($genre['id']) && is_numeric($genre['id'])) {
                    $ids[] = (int) $genre['id'];
                } elseif (is_numeric($genre)) {
                    $ids[] = (int) $genre;
                }
            }
        }

        if (empty($ids)) {
            return null;
        }

        return ',' . implode(',', array_values(array_unique($ids))) . ',';
    }

    /**
     * Bootstrap model events to ensure performance and discovery columns stay synchronized.
     */
    protected static function booted(): void
    {
        static::saving(function (Media $media) {
            $data = is_array($media->data) ? $media->data : (is_string($media->data) ? json_decode($media->data, true) : null);
            if (is_array($data)) {
                if (!isset($media->attributes['vote_average']) && isset($data['vote_average']) && is_numeric($data['vote_average'])) {
                    $media->attributes['vote_average'] = round((float) $data['vote_average'], 1);
                }
                if (!isset($media->attributes['popularity']) && isset($data['popularity']) && is_numeric($data['popularity'])) {
                    $media->attributes['popularity'] = round((float) $data['popularity'], 3);
                }
                if (!isset($media->attributes['genre_ids'])) {
                    $extractedGenres = self::extractGenreIds($data);
                    if ($extractedGenres !== null) {
                        $media->attributes['genre_ids'] = $extractedGenres;
                    }
                }
                if (!isset($media->attributes['original_language']) && !empty($data['original_language']) && is_string($data['original_language'])) {
                    $media->attributes['original_language'] = substr(strtolower(trim($data['original_language'])), 0, 10);
                }
                if (!isset($media->attributes['origin_country'])) {
                    $extractedCountry = self::extractOriginCountry($data);
                    if ($extractedCountry !== null) {
                        $media->attributes['origin_country'] = $extractedCountry;
                    }
                }
            }
        });
    }

    /**
     * Accessor for 'name' to provide seamless compatibility with TV show templates.
     */
    public function getNameAttribute(): ?string
    {
        return $this->attributes['title'] ?? ($this->data['name'] ?? null);
    }
}
