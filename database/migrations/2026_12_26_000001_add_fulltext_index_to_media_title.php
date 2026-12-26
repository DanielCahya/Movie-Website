<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Check whether an index already exists on the media table.
     */
    private function hasIndex(string $indexName): bool
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return false;
        }

        $results = DB::select('SHOW INDEX FROM `media` WHERE Key_name = ?', [$indexName]);

        return !empty($results);
    }

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('media') || DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (!$this->hasIndex('ft_media_title')) {
            DB::statement('ALTER TABLE `media` ADD FULLTEXT INDEX `ft_media_title` (`title`)');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasTable('media') || DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if ($this->hasIndex('ft_media_title')) {
            DB::statement('ALTER TABLE `media` DROP INDEX `ft_media_title`');
        }
    }
};
