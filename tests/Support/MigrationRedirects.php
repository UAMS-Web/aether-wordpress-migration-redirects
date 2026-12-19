<?php

declare(strict_types=1);

/**
 * Fixtures shared by the duplicate-pair and structural redirect tests, each of
 * which is split across two files. `tests/Pest.php` loads this file.
 */

use Illuminate\Support\Facades\File;
use Statamic\Facades\Entry;
use Statamic\Facades\Site;
use UAMSWeb\Aether\Redirects\Services\MarketingRedirectStore;
use UAMSWeb\Aether\WordPressMigrationRedirects\Services\MigrationRedirectGenerator;
use UAMSWeb\Aether\WordPressMigrationRedirects\Services\MigrationRedirectReport;
use UAMSWeb\Aether\WordPressMigrationRedirects\Support\MigrationRedirect;

/**
 * Save a kept news post, imported from the given WordPress URL.
 */
function makeDedupKeptPost(string $slug, string $originalUrl): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('dedup');
    $entry->id("dedup-{$slug}");
    $entry->slug($slug);
    $entry->data(['title' => ucfirst($slug), 'original_wordpress_url' => $originalUrl]);
    $entry->saveQuietly();
}

/**
 * A pair as the cleaner writes it.
 *
 * @return array{source: string, target: string, notes: string|null}
 */
function dedupPair(string $source, string $target, ?string $notes = null): array
{
    return ['source' => $source, 'target' => $target, 'notes' => $notes];
}

/**
 * The rows in the redirects store other than the kept posts' own moves.
 *
 * A kept post was imported, so the generator also writes its ordinary entry move, from its
 * WordPress path to its Statamic URL; that row is UAMS-Web/uams-statamic-archive#1641's, not this ticket's.
 *
 * @return list<array<string, mixed>>
 */
function dedupStoredRows(): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = app(MarketingRedirectStore::class)->all();

    return array_values(array_filter(
        $rows,
        static fn (array $row): bool => ! \is_string($row['notes'] ?? null) || ! str_starts_with($row['notes'], 'Imported entry '),
    ));
}

/**
 * Write a pair file and return its path.
 */
function dedupPairFile(string $json): string
{
    $path = storage_path('framework/testing/dedup-pairs-'.uniqid('', true).'.json');
    File::put($path, $json);

    return $path;
}

/**
 * Add the second site, `news`, beside the default one.
 */
function addNewsSite(): void
{
    config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);

    Site::setSites([
        'default' => ['name' => 'Default', 'url' => '/', 'locale' => 'en_US'],
        'news' => ['name' => 'News', 'url' => '/news-site/', 'locale' => 'en_US'],
    ]);
}

/**
 * The duplicate moves a report planned, as source path => target URL.
 *
 * A kept post that carries a WordPress post id also gets its `?p=` structural redirect, a
 * different disposition stored beside these, so the report's own list is read instead.
 *
 * @return array<string, string|null>
 */
function dedupMovesBySource(MigrationRedirectReport $report): array
{
    $moves = [];

    foreach ($report->dedupMoves as $move) {
        $moves[$move->source] = $move->target;
    }

    return $moves;
}

/**
 * Save a kept post stamped with its WordPress post id, as the importer stamps one (UAMS-Web/uams-statamic-archive#2960).
 */
function makeDedupKeptPostWithId(string $slug, string $originalUrl, int $postId, string $collection = 'dedup', string $site = 'default'): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection($collection);
    $entry->locale($site);
    $entry->id("dedup-{$collection}-{$site}-{$slug}");
    $entry->slug($slug);
    $entry->data(['title' => ucfirst($slug), 'original_wordpress_url' => $originalUrl, 'wordpress_post_id' => $postId]);
    $entry->saveQuietly();
}

/**
 * A pair as the cleaner writes it for #46, with both WordPress post ids.
 *
 * @return array{source: string, target: string, notes: string|null, source_wordpress_post_id: int|null, target_wordpress_post_id: int|null}
 */
function dedupPairWithIds(string $source, string $target, ?int $sourceId, ?int $targetId): array
{
    return ['source' => $source, 'target' => $target, 'notes' => null, 'source_wordpress_post_id' => $sourceId, 'target_wordpress_post_id' => $targetId];
}

/**
 * Create an imported post carrying whichever importer-stamped keys the case needs.
 *
 * @param  array<string, mixed>  $stamped  Extra loose data keys the importer stamps
 */
function makeImportedPost(string $slug, string $date, array $stamped = []): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('posts');
    $entry->id("posts-{$slug}");
    $entry->slug($slug);
    $entry->date($date);
    $entry->data([
        'title' => ucfirst($slug),
        // The import marker every structural synthesizer keys off.
        'original_wordpress_url' => "https://old.uams.test/{$slug}/",
        ...$stamped,
    ]);
    // saveQuietly: the generator reads persisted content, not the save events, so
    // skip the inline search-reindex cascade (UAMS-Web/uams-statamic-archive#1633).
    $entry->saveQuietly();
}

/**
 * The structural rules a generate() run planned, keyed by source.
 *
 * @return array<string, MigrationRedirect>
 */
function structuralBySource(MigrationRedirectGenerator $generator): array
{
    $bySource = [];

    foreach ($generator->generate(false)->structural as $plan) {
        $bySource[$plan->source] = $plan;
    }

    return $bySource;
}
