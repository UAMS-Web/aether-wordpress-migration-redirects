Some WordPress pages are not imported, because they were retired or were duplicates of another post. Their old addresses have no entry to compare, so you list them in a file.

## Retired pages

1. Write one path per line, without the scheme and host:

   ```text
   /about-us/team/
   /old-campaign/
   ```

2. Preview, then run again without `--dry-run`:

   ```bash
   php artisan content:generate-migration-redirects --retired-from=retired.txt --dry-run
   ```

Each path gets a `301` to the nearest part of its path that still exists on the site. `/news/old-story` goes to `/news` when `/news` is a page. The home page does not count. With no such page, the path answers `410 Gone`.

**Warning:** a full URL such as `https://old.example.test/old-campaign/` is accepted but its rule never matches ([issue](https://github.com/UAMS-Web/aether-wordpress-migration-redirects/issues/24)).

## Duplicate posts

1. Make a JSON list of pairs: the dropped post's URL as `source`, and the kept post's as `target`.

   ```json
   [
       {
           "source": "https://old.example.test/about-us-copy/",
           "target": "https://old.example.test/about-us/"
       }
   ]
   ```

2. Preview, then run again without `--dry-run`:

   ```bash
   php artisan content:generate-migration-redirects --dedup-redirects=duplicates.json --dry-run
   ```

The source redirects to the entry that was imported from the target. A pair the command cannot use is listed with the reason, and the others are still written.

## Reference

- [Command](Command.md): the options and the fields a pair may carry.
