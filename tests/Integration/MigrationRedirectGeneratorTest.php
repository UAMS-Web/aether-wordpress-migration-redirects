<?php

declare(strict_types=1);

use Illuminate\Support\Collection as IlluminateCollection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Statamic\Assets\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\GlobalSet;
use Statamic\Facades\Site;
use Statamic\Globals\Variables;
use Statamic\Stache\Repositories\CollectionRepository;
use Statamic\Stache\Stache;
use UAMSWeb\Aether\Redirects\Services\MarketingRedirectStore;
use UAMSWeb\Aether\WordPressMigrationRedirects\Services\MigrationRedirectGenerator;
use UAMSWeb\Aether\WordPressMigrationRedirects\Support\MigrationRedirect;

/**
 * Feature coverage for {@see MigrationRedirectGenerator} (UAMS-Web/uams-statamic-archive#1641).
 *
 * Runs the generator against a hermetic Stache:
 * a routed `probe` collection and a faked asset container stand in for imported
 * content, so the generator iterates only these fixtures. Proves the deterministic
 * core — a `301` for every entity whose URL changed, the retired-permalink
 * disposition (`301`-to-ancestor / `410`), idempotent re-runs, and that a
 * human-authored redirect for the same source is never clobbered.
 */
covers(MigrationRedirectGenerator::class);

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

    // A routed collection so its entries have predictable Statamic URLs.
    /** @var Statamic\Entries\Collection $collection */
    $collection = Collection::make('probe');
    $collection->sites(['default']);
    $collection->routes('/probe/{slug}');
    $collection->save();
});

/**
 * Create a probe entry carrying an optional original WordPress URL.
 */
function makeProbeEntry(string $slug, ?string $originalUrl): void
{
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('probe');
    $entry->id("probe-{$slug}");
    $entry->slug($slug);

    $data = ['title' => ucfirst($slug)];

    if ($originalUrl !== null) {
        $data['original_wordpress_url'] = $originalUrl;
    }

    $entry->data($data);
    // saveQuietly: the generator reads persisted content, not the save events, so
    // skip the inline search-reindex cascade (UAMS-Web/uams-statamic-archive#1633).
    $entry->saveQuietly();
}

/**
 * Seed a raw redirect row onto the shared default-site list.
 *
 * @param  array<string, mixed>  $row
 */
function seedRedirectRow(array $row): void
{
    /** @var Statamic\Globals\GlobalSet $set */
    $set = GlobalSet::findByHandle('redirects');
    /** @var Statamic\Sites\Site $site */
    $site = Site::default();
    /** @var Variables $vars */
    $vars = $set->in($site->handle());
    /** @var list<array<string, mixed>> $existing */
    $existing = $vars->get('redirects', []);
    $vars->set('redirects', [...$existing, $row]);
    $vars->save();
}

it('writes an approved 301 for an entry whose URL changed', function (): void {
    makeProbeEntry('moved-post', 'https://old.uams.test/2019/legacy-slug/');

    $report = app(MigrationRedirectGenerator::class)->generate(false);

    /** @var list<array<string, mixed>> $rows */
    $rows = app(MarketingRedirectStore::class)->all();

    expect($report->entryMoves)->toHaveCount(1)
        ->and($report->written)->toBeTrue()
        ->and($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray([
            'source' => '/2019/legacy-slug',
            'target_url' => '/probe/moved-post',
            'response' => '301',
            'status' => 'approved',
            'enabled' => true,
            'type' => 'redirect',
            'notes' => 'Imported entry probe-moved-post URL changed in migration.',
        ]);
});

it('skips an entry whose URL did not change', function (): void {
    // The original path already equals the current Statamic URL — a self-redirect.
    makeProbeEntry('unchanged', 'https://old.uams.test/probe/unchanged/');

    $report = app(MigrationRedirectGenerator::class)->generate(false);

    expect($report->entryMoves)->toHaveCount(0)
        ->and(app(MarketingRedirectStore::class)->all())->toHaveCount(0);
});

it('never redirects the bare site root (the imported WordPress front page)', function (): void {
    // The WordPress front page's original_wordpress_url is the base blog URL, whose
    // path reduces to the bare root `/` — not a URL that moved.
    makeProbeEntry('home', 'https://old.uams.test/');

    $report = app(MigrationRedirectGenerator::class)->generate(false);

    expect($report->entryMoves)->toHaveCount(0)
        ->and(app(MarketingRedirectStore::class)->all())->toHaveCount(0);
});

it('skips an entry that carries no original WordPress URL', function (): void {
    makeProbeEntry('native', null);

    $report = app(MigrationRedirectGenerator::class)->generate(false);

    expect($report->total())->toBe(0)
        ->and(app(MarketingRedirectStore::class)->all())->toHaveCount(0);
});

it('is idempotent — a re-run writes nothing new and never duplicates', function (): void {
    makeProbeEntry('moved-post', 'https://old.uams.test/old/');

    $generator = app(MigrationRedirectGenerator::class);
    $first = $generator->generate(false);
    $second = $generator->generate(false);

    expect($first->total())->toBe(1)
        ->and($second->total())->toBe(0)
        ->and($second->skippedExisting)->toBe(1)
        ->and(app(MarketingRedirectStore::class)->all())->toHaveCount(1);
});

it('never clobbers a human-authored redirect for the same source', function (): void {
    // A marketing redirect already covers /old with a human-chosen destination.
    seedRedirectRow([
        'id' => 'human',
        'type' => 'redirect',
        'source' => '/old',
        'target_type' => 'url',
        'target_url' => '/human-chosen',
        'response' => '301',
        'enabled' => true,
    ]);

    makeProbeEntry('moved-post', 'https://old.uams.test/old/');

    $report = app(MigrationRedirectGenerator::class)->generate(false);

    /** @var list<array<string, mixed>> $rows */
    $rows = app(MarketingRedirectStore::class)->all();

    expect($report->entryMoves)->toHaveCount(0)
        ->and($report->skippedExisting)->toBe(1)
        ->and($rows)->toHaveCount(1)
        ->and($rows[0]['target_url'])->toBe('/human-chosen');
});

it('301s a retired permalink to its nearest surviving ancestor and 410s an orphan', function (): void {
    // /probe/survivor survives; nothing at the top level does.
    makeProbeEntry('survivor', null);

    $report = app(MigrationRedirectGenerator::class)->generate(false, [
        '/probe/survivor/retired-child',
        '/orphan-top-level',
    ]);

    expect($report->ancestorMoves)->toHaveCount(1)
        ->and($report->ancestorMoves[0]->source)->toBe('/probe/survivor/retired-child')
        ->and($report->ancestorMoves[0]->target)->toBe('/probe/survivor')
        ->and($report->gone)->toHaveCount(1)
        ->and($report->gone[0]->source)->toBe('/orphan-top-level');

    /** @var list<array<string, mixed>> $rows */
    $rows = app(MarketingRedirectStore::class)->all();
    $byResponse = collect($rows)->keyBy('response');

    expect($byResponse->get('410'))->toMatchArray(['source' => '/orphan-top-level', 'target_url' => null]);
});

it('plans without writing on a dry run', function (): void {
    makeProbeEntry('moved-post', 'https://old.uams.test/old/');

    $report = app(MigrationRedirectGenerator::class)->generate(dryRun: true);

    expect($report->entryMoves)->toHaveCount(1)
        ->and($report->written)->toBeFalse()
        ->and(app(MarketingRedirectStore::class)->all())->toHaveCount(0);
});

it('writes a 301 for an asset whose URL changed', function (): void {
    // A real temp disk with a public URL so the container resolves an asset URL to
    // move to (Storage::fake drops the `url` config, leaving the asset URL null).
    $root = storage_path('framework/testing/probe-assets-'.uniqid('', true));
    File::deleteDirectory($root);
    config()->set('filesystems.disks.probe_assets_disk', [
        'driver' => 'local',
        'root' => $root,
        'url' => 'http://localhost/probe-assets',
        'visibility' => 'public',
    ]);

    /** @var Statamic\Assets\AssetContainer $container */
    $container = AssetContainer::make('probe_assets');
    $container->disk('probe_assets_disk');
    $container->title('Probe Assets');
    $container->save();

    Storage::disk('probe_assets_disk')->put('2019/doc.pdf', 'probe');

    /** @var Statamic\Assets\AssetContainer $storedContainer */
    $storedContainer = AssetContainer::find('probe_assets');
    /** @var Asset $asset */
    $asset = $storedContainer->makeAsset('2019/doc.pdf');
    $asset->data(['original_wordpress_url' => 'https://old.uams.test/wp-content/uploads/2019/doc.pdf']);
    $asset->saveQuietly();

    try {
        $report = app(MigrationRedirectGenerator::class)->generate(false);

        /** @var list<array<string, mixed>> $rows */
        $rows = app(MarketingRedirectStore::class)->all();

        expect($report->assetMoves)->toHaveCount(1)
            ->and($report->assetMoves[0]->source)->toBe('/wp-content/uploads/2019/doc.pdf')
            ->and($report->assetMoves[0]->response)->toBe('301')
            ->and($report->assetMoves[0]->notes)->toBe('Imported asset 2019/doc.pdf URL changed in migration.')
            // The asset move is written, not only reported
            ->and(array_column($rows, 'source'))->toBe(['/wp-content/uploads/2019/doc.pdf']);
    } finally {
        File::deleteDirectory($root);
    }
});

/**
 * Swap the collection repository for one that lists the given handles first and counts its
 * handles() calls, so a test can see each walk over the collections.
 *
 * @param  list<mixed>  $prepend  Handles listed ahead of the real ones
 * @param  int  $calls  Incremented on each handles() call
 */
function swapProbeCollectionRepository(array $prepend, int &$calls): void
{
    $repository = new class(app(Stache::class), $prepend, $calls) extends CollectionRepository
    {
        /** @var int */
        private $calls;

        /**
         * @param  list<mixed>  $prepend
         */
        public function __construct(Stache $stache, private readonly array $prepend, int &$calls)
        {
            parent::__construct($stache);
            $this->calls = &$calls;
        }

        /**
         * @return IlluminateCollection<int, mixed>
         */
        public function handles(): IlluminateCollection
        {
            $this->calls++;

            return collect([...$this->prepend, ...parent::handles()->all()]);
        }
    };

    Collection::swap($repository);
}

/**
 * Create an asset container on a public temp disk and return the disk root to delete afterwards.
 */
function makeProbeAssetContainer(string $handle): string
{
    $root = storage_path("framework/testing/{$handle}-".uniqid('', true));
    File::deleteDirectory($root);
    config()->set("filesystems.disks.{$handle}_disk", [
        'driver' => 'local',
        'root' => $root,
        'url' => "http://localhost/{$handle}",
        'visibility' => 'public',
    ]);

    /** @var Statamic\Assets\AssetContainer $container */
    $container = AssetContainer::make($handle);
    $container->disk("{$handle}_disk");
    $container->title(ucfirst($handle));
    $container->save();

    return $root;
}

/**
 * Store a file in a probe container and save its asset with the given data.
 *
 * @param  array<string, mixed>  $data
 */
function makeProbeAsset(string $handle, string $path, array $data): void
{
    Storage::disk("{$handle}_disk")->put($path, 'probe');

    /** @var Statamic\Assets\AssetContainer $container */
    $container = AssetContainer::find($handle);
    /** @var Asset $asset */
    $asset = $container->makeAsset($path);
    $asset->data($data);
    $asset->saveQuietly();
}

/**
 * The sources of a list of planned redirects, in order.
 *
 * @param  list<MigrationRedirect>  $plans
 * @return list<string>
 */
function probeSources(array $plans): array
{
    return array_map(static fn (MigrationRedirect $plan): string => $plan->source, $plans);
}

it('lists the ancestor moves from zero, and writes them, when a gone path is retired first', function (): void {
    makeProbeEntry('survivor', null);

    $report = app(MigrationRedirectGenerator::class)->generate(false, [
        '/orphan-top-level',
        '/probe/survivor/retired-child',
    ]);

    /** @var list<array<string, mixed>> $rows */
    $rows = app(MarketingRedirectStore::class)->all();

    expect(array_keys($report->ancestorMoves))->toBe([0])
        ->and($report->ancestorMoves[0]->target)->toBe('/probe/survivor')
        ->and(collect($rows)->pluck('response', 'source')->all())->toBe([
            '/probe/survivor/retired-child' => '301',
            '/orphan-top-level' => '410',
        ]);
});

it('dispositions retired paths with the predicate it is given', function (): void {
    // Nothing in the Stache survives, so only the caller's predicate can keep the ancestor
    $plans = app(MigrationRedirectGenerator::class)->resolveRetired(
        ['/kept-by-caller/child'],
        static fn (string $path): bool => $path === '/kept-by-caller',
    );

    expect($plans)->toHaveCount(1)
        ->and($plans[0]->response)->toBe('301')
        ->and($plans[0]->target)->toBe('/kept-by-caller');
});

it('walks the collections once however many ancestors it checks', function (): void {
    makeProbeEntry('survivor', null);

    $calls = 0;
    swapProbeCollectionRepository([], $calls);

    // Four ancestors are checked: /a/b, /a, /x/y and /x
    $plans = app(MigrationRedirectGenerator::class)->resolveRetired(['/a/b/c', '/x/y/z']);

    expect(array_map(static fn (MigrationRedirect $plan): string => $plan->response, $plans))->toBe(['410', '410'])
        ->and($calls)->toBe(1);
});

it('walks the collections once for duplicate pairs that carry no target post id', function (): void {
    makeProbeEntry('kept', 'https://old.uams.test/kept/');

    $calls = 0;
    swapProbeCollectionRepository([], $calls);

    $result = app(MigrationRedirectGenerator::class)->planDedupRedirects([
        ['source' => 'https://old.uams.test/dropped/', 'target' => 'https://old.uams.test/kept/', 'notes' => null],
    ]);

    expect(probeSources($result['moves']))->toBe(['/dropped'])
        ->and($calls)->toBe(1);
});

it('passes over a collection handle that is not a string and reads the collections after it', function (): void {
    /** @var Statamic\Entries\Entry $entry */
    $entry = Entry::make();
    $entry->collection('probe');
    $entry->id('probe-a');
    $entry->slug('a');
    $entry->data(['title' => 'A', 'original_wordpress_url' => 'https://old.uams.test/old-a/', 'wordpress_post_id' => 501]);
    $entry->saveQuietly();

    $calls = 0;
    swapProbeCollectionRepository([42], $calls);

    $report = app(MigrationRedirectGenerator::class)->generate(false, ['/probe/a/retired-child'], [
        ['source' => 'https://old.uams.test/dropped-by-url/', 'target' => 'https://old.uams.test/old-a/', 'notes' => null],
        ['source' => 'https://old.uams.test/dropped-by-id/', 'target' => 'https://public.uams.test/a/', 'notes' => null, 'source_wordpress_post_id' => null, 'target_wordpress_post_id' => 501],
    ]);

    // Each disposition walks the collections, and each one still finds the probe entry
    expect(probeSources($report->entryMoves))->toBe(['/old-a'])
        ->and(probeSources($report->structural))->toBe(['/?p=501'])
        ->and(collect($report->dedupMoves)->pluck('target', 'source')->all())->toBe([
            '/dropped-by-url' => '/probe/a',
            '/dropped-by-id' => '/probe/a',
        ])
        ->and(collect($report->ancestorMoves)->pluck('target', 'source')->all())->toBe(['/probe/a/retired-child' => '/probe/a']);
});

it('plans the attachment page of an asset listed after one that has none', function (): void {
    $root = makeProbeAssetContainer('probe_pages');

    try {
        makeProbeAsset('probe_pages', 'a-plain.pdf', []);
        makeProbeAsset('probe_pages', 'z-paged.pdf', ['wordpress_attachment_page_url' => 'https://old.uams.test/a-post/z-paged/']);

        $plans = app(MigrationRedirectGenerator::class)->planAttachmentPageRedirects();

        expect(probeSources($plans))->toBe(['/a-post/z-paged']);
    } finally {
        File::deleteDirectory($root);
    }
});

it('plans no attachment page at the site root, and no move for an asset without an original URL', function (): void {
    $root = makeProbeAssetContainer('probe_root');

    try {
        makeProbeAsset('probe_root', 'home.pdf', ['wordpress_attachment_page_url' => 'https://old.uams.test/']);

        $generator = app(MigrationRedirectGenerator::class);

        expect($generator->planAttachmentPageRedirects())->toBe([])
            ->and($generator->planAssetRedirects())->toBe([]);
    } finally {
        File::deleteDirectory($root);
    }
});

it('passes over a stored row whose source is not a string', function (): void {
    seedRedirectRow(['id' => 'broken', 'type' => 'redirect', 'source' => 42, 'response' => '301', 'enabled' => true]);
    makeProbeEntry('moved-post', 'https://old.uams.test/old/');

    $report = app(MigrationRedirectGenerator::class)->generate(false);

    expect(probeSources($report->entryMoves))->toBe(['/old'])
        ->and($report->skippedExisting)->toBe(0);
});

it("reads a stored row's use_regex flag as a boolean when keying its source", function (): void {
    seedRedirectRow(['id' => 'human', 'type' => 'redirect', 'source' => '/old', 'use_regex' => 0, 'response' => '301', 'enabled' => true]);
    makeProbeEntry('moved-post', 'https://old.uams.test/old/');

    $report = app(MigrationRedirectGenerator::class)->generate(false);

    expect($report->entryMoves)->toBe([])
        ->and($report->skippedExisting)->toBe(1);
});

it('treats a stored row with an empty source as covering no path', function (): void {
    seedRedirectRow(['id' => 'blank', 'type' => 'redirect', 'source' => '', 'response' => '301', 'enabled' => true]);

    $report = app(MigrationRedirectGenerator::class)->generate(false, ['/']);

    // An empty source would key as the site root, so it must not cover the retired root
    expect(probeSources($report->gone))->toBe(['/'])
        ->and($report->skippedExisting)->toBe(0);
});
