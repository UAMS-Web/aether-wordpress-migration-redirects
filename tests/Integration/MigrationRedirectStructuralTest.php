<?php

declare(strict_types=1);

use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\WordPressMigrationRedirects\Services\MigrationRedirectGenerator;
use UAMSWeb\Aether\WordPressMigrationRedirects\Services\StructuralRedirectSynthesizer;

/**
 * Feature coverage for the synthesized structural WordPress redirects (UAMS-Web/uams-statamic-archive#1657).
 *
 * Where {@see StructuralRedirectSynthesizerTest} proves the URL-shape rules in
 * isolation, this proves the wiring: that {@see MigrationRedirectGenerator} reads
 * the importer-stamped metadata off real Statamic entities
 * (`wordpress_source`, `wordpress_author_login`,
 * `wordpress_attachment_page_url`), resolves the archive and feed destinations
 * from the app's own routing config, and folds every synthesized rule through the
 * same idempotent, collision-safe append as the deterministic core.
 *
 * Runs against a hermetic Stache — a dated `posts`
 * collection stands in for the imported WordPress blog, so the generator iterates
 * only these fixtures.
 */
covers(MigrationRedirectGenerator::class, StructuralRedirectSynthesizer::class);

beforeEach(function (): void {
    // Provide the shared redirects global the generator reads and writes.
    /** @var Statamic\Globals\GlobalSet $set */
    $set = GlobalSet::make('redirects');
    $set->title('Redirects');
    $set->save();

    /** @var Statamic\Sites\Site $defaultSite */
    $defaultSite = Site::default();
    /** @var Variables $vars */
    $vars = $set->makeLocalization($defaultSite->handle());
    $vars->data(['redirects' => []]);
    $vars->save();

    // A dated, routed `posts` collection standing in for the imported WordPress
    // blog — dated so its entries carry the date the archives derive from, and
    // handled `posts` because that is the collection the feed and archive
    // destinations are resolved from.
    /** @var Statamic\Entries\Collection $collection */
    $collection = Collection::make('posts');
    $collection->sites(['default']);
    $collection->dated(true);
    $collection->routes('/news/{slug}');
    $collection->save();
});

it('synthesizes an ugly permalink from the stamped WordPress post id', function (): void {
    makeImportedPost('a-post', '2019-05-06', ['wordpress_post_id' => 4207]);

    $plans = structuralBySource(app(MigrationRedirectGenerator::class));

    expect($plans)->toHaveKey('/?p=4207')
        ->and($plans['/?p=4207']->target)->toBe('/news/a-post')
        ->and($plans['/?p=4207']->response)->toBe('301');
});

it('accepts a stamped post id that was re-serialized as a string', function (): void {
    makeImportedPost('a-post', '2019-05-06', ['wordpress_post_id' => '4207']);

    expect(structuralBySource(app(MigrationRedirectGenerator::class)))->toHaveKey('/?p=4207');
});

it('reads the post id from wordpress_source, and from the bare key only when that names no post (#2198)', function (array $stamped, array $expected): void {
    /** @var array<string, mixed> $stamped */
    makeImportedPost('a-post', '2019-05-06', $stamped);

    $sources = array_keys(structuralBySource(app(MigrationRedirectGenerator::class)));

    expect(array_values(array_filter($sources, fn (string $source): bool => str_starts_with($source, '/?p'))))->toBe($expected);
})->with([
    'wordpress_source alone' => [['wordpress_source' => ['site' => 'news.uams.test', 'id' => 4207, 'type' => 'post']], ['/?p=4207']],
    'wordpress_source with its id as a string' => [['wordpress_source' => ['site' => 'news.uams.test', 'id' => '4207', 'type' => 'post']], ['/?p=4207']],
    'wordpress_source over a different bare id' => [['wordpress_source' => ['site' => 'news.uams.test', 'id' => 4207, 'type' => 'post'], 'wordpress_post_id' => 1701], ['/?p=4207']],
    'a term' => [['wordpress_source' => ['site' => 'news.uams.test', 'id' => 4207, 'type' => 'term']], []],
    'a term beside a bare id' => [['wordpress_source' => ['site' => 'news.uams.test', 'id' => 4207, 'type' => 'term'], 'wordpress_post_id' => 1701], []],
    'no type, so the bare id' => [['wordpress_source' => ['site' => 'news.uams.test', 'id' => 4207], 'wordpress_post_id' => 1701], ['/?p=1701']],
    'no id, so the bare id' => [['wordpress_source' => ['site' => 'news.uams.test', 'type' => 'post'], 'wordpress_post_id' => 1701], ['/?p=1701']],
    'not a map, so the bare id' => [['wordpress_source' => 'news.uams.test', 'wordpress_post_id' => 1701], ['/?p=1701']],
]);

it('synthesizes no ugly permalink for an entry with no stamped post id', function (): void {
    makeImportedPost('a-post', '2019-05-06');

    $sources = array_keys(structuralBySource(app(MigrationRedirectGenerator::class)));

    expect(collect($sources)->filter(fn (string $s): bool => str_starts_with($s, '/?p=')))->toBeEmpty();
});

it('synthesizes the date archives its entries actually have', function (): void {
    makeImportedPost('a-post', '2019-05-06');
    makeImportedPost('b-post', '2020-11-02');

    $plans = structuralBySource(app(MigrationRedirectGenerator::class));

    expect($plans)->toHaveKeys(['/2019', '/2019/05', '/2020', '/2020/11'])
        // With no posts index mounted, an archive with no surviving ancestor is
        // declared gone rather than funnelled to the home page.
        ->and($plans['/2019/05']->response)->toBe('410')
        ->and($plans['/2019/05']->target)->toBeNull();
});

it('synthesizes an author archive from the stamped author login', function (): void {
    // `dc:creator` carries the WordPress user_login; the archive uses its slug.
    makeImportedPost('a-post', '2019-05-06', ['wordpress_author_login' => 'Nyota Uhura']);

    expect(structuralBySource(app(MigrationRedirectGenerator::class)))
        ->toHaveKey('/author/nyota-uhura');
});

it('synthesizes no WordPress archives for a natively authored entry', function (): void {
    // No original_wordpress_url: this entry never had WordPress URLs to redirect.
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('posts');
    $entry->id('posts-native');
    $entry->slug('native');
    $entry->date('2019-05-06');
    $entry->data(['title' => 'Native', 'wordpress_author_login' => 'Should Not Count']);
    $entry->saveQuietly();

    $plans = structuralBySource(app(MigrationRedirectGenerator::class));

    expect($plans)->not->toHaveKey('/2019')
        ->and($plans)->not->toHaveKey('/author/should-not-count');
});

it('301s the site feeds and every nested feed to the site RSS feed', function (): void {
    makeImportedPost('a-post', '2019-05-06');

    $plans = structuralBySource(app(MigrationRedirectGenerator::class));

    expect($plans)->toHaveKeys(['/feed', '/comments/feed'])
        ->and($plans['/feed']->target)->toBe('/feed.xml')
        ->and($plans)->toHaveKey(StructuralRedirectSynthesizer::NESTED_FEED_PATTERN)
        ->and($plans[StructuralRedirectSynthesizer::NESTED_FEED_PATTERN]->useRegex)->toBeTrue()
        ->and($plans[StructuralRedirectSynthesizer::NESTED_FEED_PATTERN]->target)->toBe('/feed.xml');
});

it('410s pagination when no posts index is mounted', function (): void {
    makeImportedPost('a-post', '2019-05-06');

    $plans = structuralBySource(app(MigrationRedirectGenerator::class));

    expect($plans)->toHaveKey(StructuralRedirectSynthesizer::PAGINATION_PATTERN)
        ->and($plans[StructuralRedirectSynthesizer::PAGINATION_PATTERN]->response)->toBe('410');
});

it('301s archives and pagination to the posts index once the collection is mounted', function (): void {
    // A mounted index is the app's own record of where the posts archive lives.
    /** @var Statamic\Entries\Collection $pages */
    $pages = Collection::make('pages');
    $pages->sites(['default']);
    $pages->routes('/{slug}');
    $pages->save();

    /** @var Statamic\Entries\Entry $index */
    $index = Entry::make();
    $index->collection('pages');
    $index->id('pages-news');
    $index->slug('news');
    $index->data(['title' => 'News']);
    $index->saveQuietly();

    /** @var Statamic\Entries\Collection $posts */
    $posts = Collection::findByHandle('posts');
    $posts->mount('pages-news');
    $posts->save();

    makeImportedPost('a-post', '2019-05-06', ['wordpress_author_login' => 'Nyota Uhura']);

    $plans = structuralBySource(app(MigrationRedirectGenerator::class));

    expect($plans['/2019']->response)->toBe('301')
        ->and($plans['/2019']->target)->toBe('/news')
        ->and($plans['/author/nyota-uhura']->target)->toBe('/news')
        ->and($plans[StructuralRedirectSynthesizer::PAGINATION_PATTERN]->response)->toBe('301')
        ->and($plans[StructuralRedirectSynthesizer::PAGINATION_PATTERN]->target)->toBe('/news');
});
