---
name: settings-languages
description: Site Settings › Languages and Translation as folded rows: Site languages, Automatic language redirect, Translation engines; each row's closed line and pill
module: languages_settings_fold
---

## How is the pane drawn?
- Folded rows (`pg_settings_fold()`, `ui/settings-fold-rows.md`) in this order: Site languages (`pgset-languages`), Automatic language redirect (`pgset-language-redirect`), Translation engines (`pgset-translation-engines`). Each row holds today's card unchanged: ids, field names, `languages.save.php` and the search words stay.
- Order, names, icons and lines: `includes/fn/languages_settings_fold.php` (`pg_languages_fold_order()`, `pg_languages_fold_face()`, `pg_languages_fold_<part>()`, pure but for `lang()`). Test: `tests/settings_languages_fold_test.php`.
- The registry's section labels ("Site Languages" and the rest) are unchanged; the rows' names are in sentence case.

## What does each closed row say?
- Site languages: the source language by its panel-language name, then "also in English and German" (`pg_languages_fold_names()`: three names, then "and 2 more"); pill "1 not served" (gray) when a target is off; "Only Turkish: no other language yet" with no target.
- Automatic language redirect: "By browser language, then location" (or "only" / "By location only"), then "the home page only" or "every page", pill On; "Off" with no pill. On with no served target: "On, but no language is served", amber On pill, attention: the pane opens on it.
- Translation engines: "<ready engines> ready", from `pg_tr_engine_options()` minus By hand, then "Google Cloud Translation not connected" when no key is stored; no pill and no attention, as Google is one engine among several.
- A part whose upgrade has not run: "Waits for the database upgrade", attention.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md
