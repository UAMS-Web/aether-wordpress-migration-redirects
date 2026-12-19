By the end of this page, the old WordPress address of an imported page will redirect to its new one.

It assumes the add-on is installed (see [Installation (README)](https://github.com/UAMS-Web/aether-wordpress-migration-redirects#installation)) on a site whose content was imported from WordPress with [`uams-web/aether-wordpress-importer`](https://github.com/UAMS-Web/aether-wordpress-importer).

## 1. Create the redirects global

In the Control Panel, under Globals, create a global set with the handle `redirects`. It needs no fields of its own.

## 2. Preview

```bash
php artisan content:generate-migration-redirects --dry-run
```

The summary counts what would be written, and nothing is saved. For a site with one imported page that moved from `/about-us/` to `/about`:

```text
Entry moves (301):     1
Duplicates (301):      0
Asset moves (301):     0
Structural URLs:       0
Retired → ancestor:    0
Retired → gone (410):  0
Skipped (existing):    0
Would write 1 migration redirect.
```

## 3. Write the redirects

```bash
php artisan content:generate-migration-redirects
```

The last line now reads `Wrote 1 migration redirect.`, and the rule is in the Redirects global.

**Warning:** the rules are written as approved, so they serve as soon as the command finishes. Preview first.

## 4. Check one

Request the old address, here `/about-us`. It answers `301` with the new one, and no template change is needed.

## Go further

- [Retired and duplicate pages](Retired-and-duplicate-pages.md): handle content that was not imported.
- [Command](Command.md): every option and what gets written.
