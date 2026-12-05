<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Check whether an index already exists on the media table.
     */
    private function hasIndex(string $indexName): bool
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'mysql') {
            $results = DB::select('SHOW INDEX FROM `media` WHERE Key_name = ?', [$indexName]);

            return !empty($results);
        }

        if ($driver === 'sqlite') {
            $results = DB::select("PRAGMA index_list('media')");
            foreach ($results as $row) {
                if (isset($row->name) && $row->name === $indexName) {
                    return true;
                }
            }

            return false;
        }

        return false;
    }

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        if (!Schema::hasTable('media')) {
            return;
        }

        Schema::table('media', function (Blueprint $table) {
            if (!Schema::hasColumn('media', 'popularity')) {
                $table->decimal('popularity', 10, 3)->default(0)->after('vote_average');
            }
            if (!Schema::hasColumn('media', 'original_language')) {
                $table->string('original_language', 10)->nullable()->after('genre_ids');
            }
            if (!Schema::hasColumn('media', 'origin_country')) {
                $table->string('origin_country', 50)->nullable()->after('original_language');
            }
        });

        // Backfill popularity, original_language, and origin_country in small batches
        // to avoid exhausting MySQL temp/undo disk space on large tables.
        $driver = DB::connection()->getDriverName();
        if ($driver === 'mysql') {
            $bounds = DB::selectOne('SELECT MIN(id) AS min_id, MAX(id) AS max_id FROM `media`');
            if ($bounds !== null && $bounds->min_id !== null && $bounds->max_id !== null) {
                $batchSize = 1000;
                $maxId = (int) $bounds->max_id;

                for ($startId = (int) $bounds->min_id; $startId <= $maxId; $startId += $batchSize) {
                    $endId = $startId + $batchSize - 1;

                    DB::statement("
                        UPDATE media
                        SET
                            popularity = COALESCE(CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data, '$.popularity')), 'null') AS DECIMAL(10,3)), 0),
                            original_language = LEFT(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(data, '$.original_language')), 'null'), 10),
                            origin_country = CASE
                                WHEN JSON_EXTRACT(data, '$.origin_country') IS NOT NULL
                                     AND JSON_TYPE(JSON_EXTRACT(data, '$.origin_country')) = 'ARRAY'
                                     AND JSON_LENGTH(JSON_EXTRACT(data, '$.origin_country')) > 0
                                THEN LEFT(CONCAT(',', REPLACE(REPLACE(REPLACE(REPLACE(CAST(JSON_EXTRACT(data, '$.origin_country') AS CHAR), '[', ''), ']', ''), '\"', ''), ' ', ''), ','), 50)
                                ELSE NULL
                            END
                        WHERE id BETWEEN ? AND ? AND data IS NOT NULL AND JSON_VALID(data)
                    ", [$startId, $endId]);
                }
            }
        } elseif ($driver === 'sqlite') {
            DB::statement("
                UPDATE media
                SET
                    popularity = COALESCE(CAST(json_extract(data, '$.popularity') AS REAL), 0),
                    original_language = json_extract(data, '$.original_language')
                WHERE data IS NOT NULL
            ");
        }

        // Add composite indexes for fast popularity sorting and Japanese anime filtering
        $needsPopIndex = !$this->hasIndex('idx_media_type_popularity_id');
        $needsLangIndex = !$this->hasIndex('idx_media_lang_type_pop');

        if ($needsPopIndex || $needsLangIndex) {
            Schema::table('media', function (Blueprint $table) use ($needsPopIndex, $needsLangIndex) {
                if ($needsPopIndex) {
                    $table->index(['media_type', 'popularity', 'id'], 'idx_media_type_popularity_id');
                }
                if ($needsLangIndex) {
                    $table->index(['original_language', 'media_type', 'popularity'], 'idx_media_lang_type_pop');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        if (!Schema::hasTable('media')) {
            return;
        }

        $hasPopIndex = $this->hasIndex('idx_media_type_popularity_id');
        $hasLangIndex = $this->hasIndex('idx_media_lang_type_pop');

        Schema::table('media', function (Blueprint $table) use ($hasPopIndex, $hasLangIndex) {
            if ($hasPopIndex) {
                $table->dropIndex('idx_media_type_popularity_id');
            }
            if ($hasLangIndex) {
                $table->dropIndex('idx_media_lang_type_pop');
            }

            if (Schema::hasColumn('media', 'origin_country')) {
                $table->dropColumn('origin_country');
            }
            if (Schema::hasColumn('media', 'original_language')) {
                $table->dropColumn('original_language');
            }
            if (Schema::hasColumn('media', 'popularity')) {
                $table->dropColumn('popularity');
            }
        });
    }
};
