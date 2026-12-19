One entry per symptom, as you meet it: the message or behavior, its cause, and the fix.

- [The command says no redirects global set was found](#the-command-says-no-redirects-global-set-was-found)

## The command says no redirects global set was found

`content:generate-migration-redirects` stops, with or without `--dry-run`:

```text
No "redirects" global set was found. Create a global set with the handle "redirects" in the Control Panel, under Globals, then run the command again.
```

**Cause:** the command writes its rules to a global set with the handle `redirects`, and the site has none. `uams-web/aether-redirects` leaves creating it to the site.

**Fix:** in the Control Panel, under Globals, create a global set with the handle `redirects`. It needs no fields of its own. Then run the command again.
