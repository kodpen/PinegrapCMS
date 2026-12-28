---
name: settings-languages-redirect-engines
description: Site Settings › Languages and Translation, the rows Automatic language redirect and Translation engines as drawn open (#12376): switch and segmented choices, the connect row and engine value rows
---

## How are the redirect and engines rows drawn open?
- Automatic language redirect: the switch "Send visitors to their language" with one help line (and the amber line when no target is served); under it, shown while it is on and posted either way (`collapse-switcher` on `#language_redirect_row`), "What decides the language" and "Pages that are redirected" as `pg-seg` with one help line each, then the fallback language.
- Under them the operator's own browser as a meta line and `pg_geo_settings_lead()`, the line that leads to the Location database row (`settings-location-database-row.md`).
- Translation engines: Google Cloud Translation as a connect row (`#pgsub-google-translate`, pill Connected or Not connected, "Connect in Connections"); the browser engine, Browser AI, Pinegrap AI and Claude as value rows with pill Ready or Not ready (`pg_languages_engine_rows()`: a ready engine says how it runs, a waiting one its reason); "Where the browser shows its translation packs" folded; the attribution switch; the style note.
- "The home page only" with a home page not drawn from a design (`pg_lang_redirect_home_designed()`) redirects nobody (`pg_lang_redirect_page()`): the row says "On, but the home page is not drawn from a design" (amber, attention), the open row an amber line under Pages that are redirected, and the operator's own check is left out (#13136).
- Before #12376 the redirect drew a second icon tile in its row and an old popover; the engines were paragraphs.


## What stays?
- Field names, ids (`pgset-language-redirect`, `pgset-translation-engines`, `pgsub-google-translate`), `languages.save.php` and the search words. Test: `tests/settings_languages_fold_test.php`.

Related: docs/memory/ui/settings-languages.md, docs/memory/ui/settings-fold-rows.md
