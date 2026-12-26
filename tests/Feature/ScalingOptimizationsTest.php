<?php

namespace Tests\Feature;

use App\Http\Livewire\Search;
use App\Jobs\SyncMediaItemsJob;
use App\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ScalingOptimizationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_media_items_job_upserts_items_and_extracts_metadata(): void
    {
        $job = new SyncMediaItemsJob([
            [
                'id' => 55501,
                'title' => 'Queued Movie',
                'poster_path' => '/queued.jpg',
                'vote_average' => 8.45,
                'popularity' => 123.4567,
                'genre_ids' => [28, 16],
                'original_language' => 'ja',
                'origin_country' => ['JP'],
            ],
        ], 'movie', true);

        $job->handle();

        $media = Media::where('tmdb_id', 55501)->where('media_type', 'movie')->first();
        $this->assertNotNull($media);
        $this->assertEquals('Queued Movie', $media->title);
        $this->assertEquals(8.5, (float) $media->vote_average);
        $this->assertEquals(123.457, (float) $media->popularity);
        $this->assertEquals(',28,16,', $media->genre_ids);
        $this->assertEquals('ja', $media->original_language);
        $this->assertEquals(',JP,', $media->origin_country);
    }

    public function test_sync_media_items_job_does_not_overwrite_when_overwrite_is_false(): void
    {
        Media::create([
            'tmdb_id' => 55502,
            'media_type' => 'movie',
            'title' => 'Rich Local Movie',
            'poster_path' => '/rich.jpg',
            'data' => [
                'id' => 55502,
                'title' => 'Rich Local Movie',
                'videos' => ['results' => [['key' => 'abc123']]],
            ],
        ]);

        $job = new SyncMediaItemsJob([
            [
                'id' => 55502,
                'media_type' => 'movie',
                'title' => 'Stub Overwrite Attempt',
                'poster_path' => '/stub.jpg',
            ],
        ], 'movie', false);

        $job->handle();

        $media = Media::where('tmdb_id', 55502)->where('media_type', 'movie')->first();
        $this->assertEquals('Rich Local Movie', $media->title);
        $this->assertArrayHasKey('videos', $media->data);
    }

    public function test_home_page_dispatches_sync_job_only_on_cache_miss(): void
    {
        Queue::fake();
        config(['services.tmdb.token' => 'fake-token']);

        Http::fake([
            'https://api.themoviedb.org/3/*' => Http::response([
                'results' => [
                    [
                        'id' => 77701,
                        'title' => 'Cached Home Movie',
                        'name' => 'Cached Home Movie',
                        'poster_path' => '/home.jpg',
                        'vote_average' => 7.9,
                        'genre_ids' => [28],
                    ],
                ],
            ], 200),
        ]);

        // First request (cache miss) dispatches SyncMediaItemsJob
        $this->get('/')->assertStatus(200);
        Queue::assertPushed(SyncMediaItemsJob::class);

        // Second request (warm cache hit) must NOT dispatch SyncMediaItemsJob again
        Queue::fake();
        $this->get('/')->assertStatus(200);
        Queue::assertNothingPushed();
    }

    public function test_home_page_serves_stale_cache_when_tmdb_fails(): void
    {
        Cache::put('tmdb:popular_movies:stale', [
            [
                'id' => 88801,
                'title' => 'Stale Resilient Movie',
                'poster_path' => '/stale.jpg',
                'vote_average' => 8.1,
                'genre_ids' => [28],
            ],
        ], now()->addDays(7));

        config(['services.tmdb.token' => 'fake-token']);
        Http::fake(fn () => Http::response(null, 503));

        $response = $this->get('/');
        $response->assertStatus(200);
        $response->assertSee('Stale Resilient Movie');
    }

    public function test_livewire_search_dispatches_non_overwriting_sync_job(): void
    {
        Queue::fake();
        config(['services.tmdb.token' => 'fake-token']);

        Http::fake([
            'https://api.themoviedb.org/3/search/multi*' => Http::response([
                'results' => [
                    [
                        'id' => 99901,
                        'media_type' => 'movie',
                        'title' => 'Queued Search Result',
                        'poster_path' => '/qsr.jpg',
                    ],
                ],
            ], 200),
        ]);

        Livewire::test(Search::class)
            ->set('search', 'Queued Search Result')
            ->assertSee('Queued Search Result');

        Queue::assertPushed(SyncMediaItemsJob::class, function (SyncMediaItemsJob $job) {
            return $job->overwrite === false && count($job->items) === 1;
        });
    }

    public function test_search_page_returns_discovered_items_immediately_before_queue_runs(): void
    {
        Queue::fake();
        config(['services.tmdb.token' => 'fake-token']);

        Http::fake([
            'https://api.themoviedb.org/3/search/multi*' => Http::response([
                'results' => [
                    [
                        'id' => 99905,
                        'media_type' => 'movie',
                        'title' => 'Instant Discovered Film',
                        'poster_path' => '/instant.jpg',
                        'vote_average' => 8.0,
                    ],
                ],
            ], 200),
        ]);

        $response = $this->get('/search?q=Instant');
        $response->assertStatus(200);
        $response->assertSee('Instant Discovered Film');
        Queue::assertPushed(SyncMediaItemsJob::class);
    }
}
