# Aether WordPress Migration Redirects

A Statamic add-on for the migration redirect generator, which builds redirects from a WordPress site's URLs while the site migrates to Statamic. A site can remove the add-on once its migration is finished, and the code is kept for later migrations.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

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

- A source that an existing redirect already covers is skipped, so the command is safe to run again after a re-import.
- `--retired-from=<file>` takes one retired WordPress permalink per line. Each becomes a `301` to its nearest surviving ancestor, or a `410`.
- `--dedup-redirects=<file>` takes a JSON list of `source` and `target` pairs for posts dropped as duplicates. Pairs that carry WordPress post ids also need `--dedup-site=<handle>`.
- Where a `posts` collection exists, the WordPress feed URLs point to `/feed.xml`, which `uams-web/aether-posts` serves.
- The `?p=<id>` and `?page_id=<id>` redirects are written here, but `uams-web/aether-redirects` matches paths only. A site serves them with its own middleware.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
