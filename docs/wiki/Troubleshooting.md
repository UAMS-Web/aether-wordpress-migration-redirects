One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The command says no redirects global set was found](#the-command-says-no-redirects-global-set-was-found)
- [A retired address still answers 404](#a-retired-address-still-answers-404)
- [A query address such as /?p=12 does not redirect](#a-query-address-such-as-p12-does-not-redirect)
- [Every line reads 0 except Skipped](#every-line-reads-0-except-skipped)
- [The command asks for --dedup-site](#the-command-asks-for---dedup-site)

## The command says no redirects global set was found

`content:generate-migration-redirects` stops, with or without `--dry-run`:

```text
No "redirects" global set was found. Create a global set with the handle "redirects" in the Control Panel, under Globals, then run the command again.
```

**Cause:** the command writes its rules to a global set with the handle `redirects`, and the site has none. `uams-web/aether-redirects` leaves creating it to the site.

**Fix:** in the Control Panel, under Globals, create a global set with the handle `redirects`. It needs no fields of its own. Then run the command again.

## A retired address still answers 404

The rule in the Redirects global has a source that starts with `/https://`.

**Cause:** the `--retired-from` file held a full URL, and the command reads each line as a path ([issue](https://github.com/UAMS-Web/aether-wordpress-migration-redirects/issues/24)).

**Fix:** delete those rules, keep only the path on each line of the file, and run the command again.

## A query address such as /?p=12 does not redirect

**Cause:** `uams-web/aether-redirects` matches paths only, so the rule is stored but not matched.

**Fix:** serve these rules with middleware in the site.

## Every line reads 0 except Skipped

```text
Skipped (existing):    4
Wrote 0 migration redirects.
```

**Cause:** every source already has a rule, from an earlier run or written by hand. Existing rules are never overwritten.

**Fix:** none is needed. To regenerate a rule, delete it from the Redirects global first.

## The command asks for --dedup-site

```text
Duplicate redirect pairs carry WordPress post ids, which repeat across sites: pass --dedup-site=<handle> with the site their posts were imported into.
```

**Cause:** a pair carries a post id, and each WordPress subsite numbers its posts from the start.

**Fix:** add `--dedup-site=<handle>` with the handle of the site those posts were imported into.
