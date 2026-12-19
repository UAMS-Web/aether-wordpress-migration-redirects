# Aether WordPress Migration Redirects

A Statamic add-on for the migration redirect generator, which builds redirects from a WordPress site's URLs while the site migrates to Statamic. A site can remove the add-on once its migration is finished, and the code is kept for later migrations.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later
- The PHP `gd` extension, which packages that the dependencies bring in require
- A global set with the handle `redirects`, which the site creates (Control Panel, under Globals). The command writes its rules there, and stops with a message when the set is missing.
- Content imported from WordPress by [`uams-web/aether-wordpress-importer`](https://github.com/UAMS-Web/aether-wordpress-importer), or stamped with the same fields. Without them there is nothing to redirect.

The add-on installs two others, which have requirements of their own:

- `uams-web/aether-posts` makes news release PDFs with headless Chrome, so a server that saves news releases needs [Node and Chrome](https://spatie.be/docs/browsershot/v5/requirements).
- `uams-web/aether-redirects` needs a patch in the host on a site that has `redirect_domains` or `redirect_hosts` collections. See [its README](https://github.com/UAMS-Web/aether-redirects#host-patch-requirement).

## Installation

```bash
composer require uams-web/aether-wordpress-migration-redirects
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand.

## Usage

The add-on reads the `original_wordpress_url` that a WordPress import stamped on each entry and asset, and writes the redirects that `uams-web/aether-redirects` serves. Preview the map first, then write it:

```bash
php artisan content:generate-migration-redirects --dry-run
php artisan content:generate-migration-redirects
```

- The rules are written as approved, so they serve as soon as the command finishes. `uams-web/aether-redirects` answers a `404` with them, with no template change.
- A source that an existing redirect already covers is skipped, so the command is safe to run again after a re-import.
- Sources are matched by path only. On a multisite, the first rule planned for a path wins, and later ones are counted as skipped.
- `--retired-from=<file>` takes one retired WordPress permalink per line, as a full URL or a path. Each becomes a `301` to its nearest surviving ancestor, or a `410`.
- `--dedup-redirects=<file>` takes a JSON list of `source` and `target` pairs for posts dropped as duplicates. Pairs that carry WordPress post ids also need `--dedup-site=<handle>`.
- Where a `posts` collection exists, the WordPress feed URLs point to `/feed.xml`, which `uams-web/aether-posts` serves.
- The `?p=<id>` and `?page_id=<id>` redirects are written here, but `uams-web/aether-redirects` matches paths only. A site serves them with its own middleware.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
