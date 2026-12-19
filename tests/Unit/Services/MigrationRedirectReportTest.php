<?php

declare(strict_types=1);

use UAMSWeb\Aether\WordPressMigrationRedirects\Services\MigrationRedirectReport;
use UAMSWeb\Aether\WordPressMigrationRedirects\Support\MigrationRedirect;

covers(MigrationRedirectReport::class);

/**
 * `MigrationRedirectReport` carries one generator run's rules by provenance, and lists or counts
 * them across every category (UAMS-Web/uams-statamic#928).
 */

/**
 * A report with one distinct rule in each category, and the rules in write order.
 *
 * @return array{0: MigrationRedirectReport, 1: list<MigrationRedirect>}
 */
function migrationRedirectReportOfEach(): array
{
    $entry = MigrationRedirect::moved('/entry', '/to-entry');
    $dedup = MigrationRedirect::moved('/dedup', '/to-dedup');
    $asset = MigrationRedirect::moved('/asset', '/to-asset');
    $structural = MigrationRedirect::moved('/structural', '/to-structural');
    $ancestor = MigrationRedirect::moved('/ancestor', '/to-ancestor');
    $gone = MigrationRedirect::gone('/gone');

    return [
        new MigrationRedirectReport(
            entryMoves: [$entry],
            assetMoves: [$asset],
            structural: [$structural],
            ancestorMoves: [$ancestor],
            gone: [$gone],
            skippedExisting: 0,
            written: false,
            dedupMoves: [$dedup],
        ),
        [$entry, $dedup, $asset, $structural, $ancestor, $gone],
    ];
}

it('lists every rule in write order: entries, duplicates, assets, structural, ancestors, then gone', function (): void {
    [$report, $expected] = migrationRedirectReportOfEach();

    expect($report->all())->toBe($expected)
        ->and($report->total())->toBe(6);
});

it('lists and counts nothing for an empty run', function (): void {
    $report = new MigrationRedirectReport([], [], [], [], [], 0, false);

    expect($report->all())->toBe([])
        ->and($report->total())->toBe(0);
});
