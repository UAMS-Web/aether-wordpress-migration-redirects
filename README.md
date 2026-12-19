# Aether WordPress Migration Redirects

A Statamic add-on for the migration redirect generator, which builds redirects from a WordPress site's URLs while the site migrates to Statamic. A site can remove the add-on once its migration is finished, and the code is kept for later migrations.

The generator is moving here from the UAMS site ([`UAMS-Web/aether-wordpress-migration-redirects#5`](https://github.com/UAMS-Web/aether-wordpress-migration-redirects/issues/5)). Until it does, the add-on registers its service provider and does nothing else.

## Requirements

- PHP 8.4 or later
- Statamic 6.43.2 or later

## Installation

```bash
composer require uams-web/aether-wordpress-migration-redirects
```

Statamic discovers the service provider through `extra.laravel.providers` in `composer.json`, so there is nothing to register by hand.

## License

MIT. See [`LICENSE`](LICENSE).

## Development

- [Development guide](docs/DEVELOPMENT.md): the host application the add-on is exercised in, and the commands to run.
- [Submission checklist](docs/SUBMISSION.md): the Packagist and Marketplace steps.
- `composer ci` runs the gate: repository guards, Pint, Rector, Larastan and Pest.
