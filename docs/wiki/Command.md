`content:generate-migration-redirects` builds the redirects and writes them to the `redirects` global, which [`uams-web/aether-redirects`](https://github.com/UAMS-Web/aether-redirects) serves.

## Options

| Option | Value | Effect |
| --- | --- | --- |
| `--dry-run` | none | Reports what would be written, and writes nothing. |
| `--retired-from` | a file, one URL or path per line | Redirects each retired path, or marks it `410 Gone`. |
| `--dedup-redirects` | a JSON file | Redirects each dropped duplicate to the kept post. |
| `--dedup-site` | a site handle | The site the duplicates were imported into. Required when a pair carries a post id. |

The command exits `1` without writing when the global is missing, a file cannot be read, the duplicate file is not a JSON list, or `--dedup-site` is missing or unknown. Otherwise it exits `0`.

## Duplicate pair fields

| Field | Required | Meaning |
| --- | --- | --- |
| `source` | yes | The dropped post's WordPress URL. |
| `target` | yes | The kept post's WordPress URL. |
| `source_wordpress_post_id` | no | The dropped post's WordPress post id. |
| `target_wordpress_post_id` | no | The kept post's post id. When given, the kept entry is found by it instead of by URL. |
| `notes` | no | Stored on the rule. |

## What gets written

| Source | Written when | Destination |
| --- | --- | --- |
| An entry's or asset's WordPress URL | its URL changed | the new URL |
| `/?p=<id>` | an imported entry has a post id | the entry |
| An attachment page | an asset records one | the asset |
| `/YYYY` and `/YYYY/MM` | imported entries are dated | the page the `posts` collection is mounted on, else as a retired path |
| `/author/<name>` | imported entries record an author | the same as the date archives |
| Feeds, such as `/feed` and `/news/feed` | a `posts` collection exists | `/feed.xml` |
| `/page/<number>` | a `posts` collection exists | the mounted page, else `410 Gone` |

**Note:** `uams-web/aether-redirects` matches paths only, so the `/?p=<id>` rules need middleware in the site to serve them.

Running the command again is safe. A source that already has a rule, whether generated or written by hand, is skipped. Sources are paths, so on a multisite the first rule for a path wins.

## Summary lines

| Line | Counts |
| --- | --- |
| Entry moves | entries whose URL changed |
| Duplicates | dropped duplicates |
| Asset moves | assets whose URL changed |
| Structural URLs | the archive, feed, pagination, attachment page and `?p=` rules |
| Retired → ancestor | retired paths sent to a page above them |
| Retired → gone | retired paths marked `410 Gone` |
| Skipped (existing) | sources that already had a rule |
