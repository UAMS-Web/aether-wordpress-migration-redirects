<?php

declare(strict_types=1);

// The slug a real duplicate set's dropped post carries (UAMS-Web/uams-statamic-archive#2960)
// cspell:ignore formerstudent
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use UAMSWeb\Aether\WordPressMigrationRedirects\Console\Commands\GenerateMigrationRedirects;
use UAMSWeb\Aether\WordPressMigrationRedirects\Services\MigrationRedirectGenerator;

/**
 * Coverage for UAMS-Web/uams-statamic-archive#2943: the WXR cleaner's duplicate redirect pairs become one `301` each, from a
 * dropped news duplicate's WordPress path to its kept post's Statamic URL.
 *
 * A dropped duplicate is never imported, so only the kept post has an entry, found through its
 * `original_wordpress_url`. Runs against a hermetic Stache with a routed `dedup` collection, as
 * MigrationRedirectGeneratorTest does for the rest of the generator.
 */
covers(GenerateMigrationRedirects::class, MigrationRedirectGenerator::class);

beforeEach(function (): void {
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

    /** @var Statamic\Entries\Collection $collection */
    $collection = Collection::make('dedup');
    $collection->sites(['default']);
    $collection->routes('/news/{slug}');
    $collection->save();
});

it('resolves a pair without a target id by URL, beside one resolved by id (#2960)', function (): void {
    makeDedupKeptPost('by-url', 'https://news.uams.test/2010/01/01/by-url/');
    makeDedupKeptPostWithId('by-id', 'https://uams-news.test/?p=500', 500);

    $report = app(MigrationRedirectGenerator::class)->generate(false, [], [
        dedupPair('https://news.uams.test/2010/01/01/url-dropped/', 'https://news.uams.test/2010/01/01/by-url/'),
        dedupPairWithIds('https://news.uams.edu/2010/01/01/id-dropped/', 'https://news.uams.edu/2010/01/01/by-id/', 501, 500),
    ]);

    expect($report->dedupRefused)->toBe([])
        ->and(dedupMovesBySource($report))->toBe([
            '/2010/01/01/url-dropped' => '/news/by-url',
            '/2010/01/01/id-dropped' => '/news/by-id',
        ]);
});

it("refuses a pair whose target id is another pair's dropped post (#2960)", function (): void {
    makeDedupKeptPostWithId('b', 'https://uams-news.test/?p=2', 2);
    makeDedupKeptPostWithId('c', 'https://uams-news.test/?p=3', 3);

    // a was dropped for post 2, but post 2 was itself dropped for post 3; the URLs share
    // nothing, so only the ids show it
    $report = app(MigrationRedirectGenerator::class)->generate(false, [], [
        dedupPairWithIds('https://news.uams.edu/a/', 'https://news.uams.edu/b-public/', 1, 2),
        dedupPairWithIds('https://news.uams.edu/b-other/', 'https://news.uams.edu/c/', 2, 3),
    ]);

    expect(array_column($report->dedupRefused, 'reason', 'source'))->toBe(['https://news.uams.edu/a/' => 'the target is itself a dropped duplicate'])
        ->and(dedupMovesBySource($report))->toBe(['/b-other' => '/news/c']);
});

it("refuses a target id two entries carry, and resolves it among one site's entries when a site is named (#2960)", function (): void {
    addNewsSite();

    /** @var Statamic\Entries\Collection $collection */
    $collection = Collection::make('dedup_sites');
    $collection->sites(['default', 'news']);
    $collection->routes(['default' => '/default-posts/{slug}', 'news' => '/news-posts/{slug}']);
    $collection->save();

    // Post 40 on two WordPress subsites, imported to two Statamic sites
    makeDedupKeptPostWithId('elsewhere', 'https://uams-other.test/?p=40', 40, 'dedup_sites', 'default');
    makeDedupKeptPostWithId('kept', 'https://uams-news.test/?p=40', 40, 'dedup_sites', 'news');

    $pair = dedupPairWithIds('https://news.uams.edu/dropped/', 'https://news.uams.edu/kept/', 41, 40);
    $generator = app(MigrationRedirectGenerator::class);

    $everySite = $generator->planDedupRedirects([$pair]);
    $newsOnly = $generator->planDedupRedirects([$pair], 'news');

    expect($everySite['moves'])->toBe([])
        ->and(array_column($everySite['refused'], 'reason'))->toBe(["more than one entry has the target's WordPress post id 40"])
        ->and($newsOnly['refused'])->toBe([])
        ->and($newsOnly['moves'])->toHaveCount(1)
        ->and((string) $newsOnly['moves'][0]->target)->toEndWith('/news-posts/kept');
});

it("reads each row's WordPress post ids, and reports a row whose id is not a positive integer (#2960)", function (): void {
    makeDedupKeptPostWithId('int-id', 'https://uams-news.test/?p=70', 70);
    makeDedupKeptPostWithId('string-id', 'https://uams-news.test/?p=71', 71);
    $path = dedupPairFile((string) json_encode([
        ['source' => 'https://news.uams.edu/a/', 'target' => 'https://news.uams.edu/int-id/', 'source_wordpress_post_id' => 80, 'target_wordpress_post_id' => 70],
        ['source' => 'https://news.uams.edu/b/', 'target' => 'https://news.uams.edu/string-id/', 'source_wordpress_post_id' => ' 81 ', 'target_wordpress_post_id' => '71'],
        ['source' => 'https://news.uams.edu/c/', 'target' => 'https://news.uams.edu/zero/', 'target_wordpress_post_id' => 0],
        ['source' => 'https://news.uams.edu/d/', 'target' => 'https://news.uams.edu/word/', 'source_wordpress_post_id' => 'twelve'],
        ['source' => 'https://news.uams.edu/e/', 'target' => 'https://news.uams.edu/float/', 'target_wordpress_post_id' => 7.5],
    ]));

    try {
        expect(Artisan::call('content:generate-migration-redirects', ['--dedup-redirects' => $path, '--dedup-site' => 'default', '--dry-run' => true]))->toBe(0);
        $output = Artisan::output();

        expect($output)->toContain('Duplicates (301):      2')
            ->and($output)->toContain('Duplicate pair not written (row 3 has a target_wordpress_post_id that is not a positive integer): https://news.uams.edu/c/ -> https://news.uams.edu/zero/')
            ->and($output)->toContain('Duplicate pair not written (row 4 has a source_wordpress_post_id that is not a positive integer): https://news.uams.edu/d/ -> https://news.uams.edu/word/')
            ->and($output)->toContain('Duplicate pair not written (row 5 has a target_wordpress_post_id that is not a positive integer): https://news.uams.edu/e/ -> https://news.uams.edu/float/');
    } finally {
        File::delete($path);
    }
});

it('requires --dedup-site when a pair carries a WordPress post id, and writes nothing without it (#2960)', function (array $ids, ?string $site): void {
    makeDedupKeptPostWithId('kept', 'https://uams-news.test/?p=90', 90);
    $path = dedupPairFile((string) json_encode([
        ['source' => 'https://news.uams.edu/plain/', 'target' => 'https://news.uams.edu/kept/'],
        ['source' => 'https://news.uams.edu/dropped/', 'target' => 'https://news.uams.edu/kept/', ...$ids],
    ]));
    $options = ['--dedup-redirects' => $path];

    if ($site !== null) {
        $options['--dedup-site'] = $site;
    }

    try {
        expect(Artisan::call('content:generate-migration-redirects', $options))->toBe(1)
            ->and(Artisan::output())->toContain('pass --dedup-site=<handle> with the site their posts were imported into')
            ->and(dedupStoredRows())->toBe([]);
    } finally {
        File::delete($path);
    }
})->with([
    'a target id, no option' => [['target_wordpress_post_id' => 90], null],
    'a source id only, no option' => [['source_wordpress_post_id' => 91], null],
    'a target id, a blank option' => [['target_wordpress_post_id' => 90], '  '],
]);

it('refuses a --dedup-site that names no site, and writes nothing (#2960)', function (): void {
    makeDedupKeptPostWithId('kept', 'https://uams-news.test/?p=90', 90);
    $path = dedupPairFile((string) json_encode([
        ['source' => 'https://news.uams.edu/dropped/', 'target' => 'https://news.uams.edu/kept/', 'target_wordpress_post_id' => 90],
    ]));

    try {
        expect(Artisan::call('content:generate-migration-redirects', ['--dedup-redirects' => $path, '--dedup-site' => 'no-such-site']))->toBe(1)
            ->and(Artisan::output())->toContain('No site has the handle given to --dedup-site: no-such-site')
            ->and(dedupStoredRows())->toBe([]);
    } finally {
        File::delete($path);
    }
});

it('needs no --dedup-site for a file without post ids, and accepts one there (#2960)', function (?string $site): void {
    addNewsSite();

    makeDedupKeptPost('kept', 'https://news.uams.test/kept/');
    $path = dedupPairFile((string) json_encode([
        ['source' => 'https://news.uams.test/dropped/', 'target' => 'https://news.uams.test/kept/'],
    ]));
    $options = ['--dedup-redirects' => $path];

    if ($site !== null) {
        $options['--dedup-site'] = $site;
    }

    try {
        expect(Artisan::call('content:generate-migration-redirects', $options))->toBe(0)
            ->and(array_column(dedupStoredRows(), 'target_url', 'source'))->toBe(['/dropped' => '/news/kept']);
    } finally {
        File::delete($path);
    }
})->with([
    'no option' => [null],
    'the news site' => ['news'],
]);

it("looks a pair's post id up among the --dedup-site site's entries only (#2960)", function (string $site): void {
    addNewsSite();

    /** @var Statamic\Entries\Collection $collection */
    $collection = Collection::make('dedup_sites');
    $collection->sites(['default', 'news']);
    $collection->routes(['default' => '/default-posts/{slug}', 'news' => '/news-posts/{slug}']);
    $collection->save();

    // Post 40 on two WordPress subsites, imported to two Statamic sites
    makeDedupKeptPostWithId('elsewhere', 'https://uams-other.test/?p=40', 40, 'dedup_sites', 'default');
    makeDedupKeptPostWithId('kept', 'https://uams-news.test/?p=40', 40, 'dedup_sites', 'news');
    $path = dedupPairFile((string) json_encode([
        ['source' => 'https://news.uams.edu/dropped/', 'target' => 'https://news.uams.edu/kept/', 'source_wordpress_post_id' => 41, 'target_wordpress_post_id' => 40],
    ]));

    try {
        expect(Artisan::call('content:generate-migration-redirects', ['--dedup-redirects' => $path, '--dedup-site' => $site]))->toBe(0);

        $targets = array_column(dedupStoredRows(), 'target_url', 'source');

        expect($targets)->toHaveKey('/dropped')
            ->and(mustBeString($targets['/dropped'], "the dropped post's target"))->toEndWith($site === 'news' ? '/news-posts/kept' : '/default-posts/elsewhere');
    } finally {
        File::delete($path);
    }
})->with([
    'the news site' => ['news'],
    'the default site' => ['default'],
]);

it('goes on to the next pair after a target post id no entry carries or two entries carry (#2960)', function (): void {
    makeDedupKeptPostWithId('one', 'https://uams-news.test/?p=40', 40);
    makeDedupKeptPostWithId('two', 'https://uams-other.test/?p=40', 40);
    makeDedupKeptPostWithId('kept', 'https://uams-news.test/?p=50', 50);

    $result = app(MigrationRedirectGenerator::class)->planDedupRedirects([
        dedupPairWithIds('https://news.uams.edu/miss/', 'https://news.uams.edu/missing/', null, 12240),
        dedupPairWithIds('https://news.uams.edu/ambiguous/', 'https://news.uams.edu/one/', null, 40),
        dedupPairWithIds('https://news.uams.edu/dropped/', 'https://news.uams.edu/kept/', null, 50),
    ]);

    expect(array_column($result['refused'], 'source'))->toBe(['https://news.uams.edu/miss/', 'https://news.uams.edu/ambiguous/'])
        ->and(collect($result['moves'])->pluck('target', 'source')->all())->toBe(['/dropped' => '/news/kept']);
});

it('refuses a pair whose target post id only an entry with no URL carries (#2960)', function (): void {
    // No route, so the entry has no Statamic URL to send the dropped post to
    /** @var Statamic\Entries\Collection $collection */
    $collection = Collection::make('dedup_unrouted');
    $collection->sites(['default']);
    $collection->save();

    makeDedupKeptPostWithId('unrouted', 'https://uams-news.test/?p=600', 600, 'dedup_unrouted');

    $result = app(MigrationRedirectGenerator::class)->planDedupRedirects([
        dedupPairWithIds('https://news.uams.edu/dropped/', 'https://news.uams.edu/unrouted/', null, 600),
    ]);

    expect($result['moves'])->toBe([])
        ->and(array_column($result['refused'], 'reason'))->toBe(["no entry has the target's WordPress post id 600"]);
});

it('reads a stamped post id of zero as no post id (#2960)', function (int|string $zero): void {
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('dedup');
    $entry->id('dedup-zero');
    $entry->slug('zero');
    $entry->data(['title' => 'Zero', 'original_wordpress_url' => 'https://uams-news.test/zero/', 'wordpress_post_id' => $zero]);
    $entry->saveQuietly();

    $result = app(MigrationRedirectGenerator::class)->planDedupRedirects([
        dedupPairWithIds('https://news.uams.edu/dropped/', 'https://news.uams.edu/zero/', null, 0),
    ]);

    expect($result['moves'])->toBe([])
        ->and(array_column($result['refused'], 'reason'))->toBe(["no entry has the target's WordPress post id 0"]);
})->with([
    'the integer 0' => [0],
    'the string 0' => ['0'],
]);

it('passes over an entry with no import marker and resolves the imported entry after it by its post id (#927)', function (): void {
    // Saved first, and first by id and slug, so the walk meets it before the imported post. It
    // carries the target's post id but no original_wordpress_url, so it is not an imported post.
    /** @var Statamic\Entries\Entry $native */
    $native = Entry::make();
    $native->collection('dedup');
    $native->id('dedup-dedup-default-aaa-native');
    $native->slug('aaa-native');
    $native->data(['title' => 'Native', 'wordpress_post_id' => 700]);
    $native->saveQuietly();

    makeDedupKeptPostWithId('mmm-kept', 'https://uams-news.test/?p=700', 700);

    $report = app(MigrationRedirectGenerator::class)->generate(false, [], [
        dedupPairWithIds('https://news.uams.edu/dropped/', 'https://news.uams.edu/mmm-kept/', null, 700),
    ]);

    expect($report->dedupRefused)->toBe([])
        ->and(dedupMovesBySource($report))->toBe(['/dropped' => '/news/mmm-kept']);
});

it("resolves a pair by the id in the kept entry's wordpress_source, and never by a term's id (#2198)", function (string $type, array $moves, array $reasons): void {
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('dedup');
    $entry->id('dedup-source');
    $entry->slug('kept');
    $entry->data([
        'title' => 'Kept',
        'original_wordpress_url' => 'https://uams-news.test/?p=800',
        'wordpress_source' => ['site' => 'uams-news.test', 'id' => 800, 'type' => $type],
    ]);
    $entry->saveQuietly();

    $result = app(MigrationRedirectGenerator::class)->planDedupRedirects([
        dedupPairWithIds('https://news.uams.edu/dropped/', 'https://news.uams.edu/kept/', null, 800),
    ]);

    expect(collect($result['moves'])->pluck('target', 'source')->all())->toBe($moves)
        ->and(array_column($result['refused'], 'reason'))->toBe($reasons);
})->with([
    'a post' => ['post', ['/dropped' => '/news/kept'], []],
    'a term' => ['term', [], ["no entry has the target's WordPress post id 800"]],
]);
