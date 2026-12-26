---
name: settings-languages
description: Site Settings › Languages and Translation as folded rows: each row's closed line and pill, a target language as a list row with its drawer
module: languages_settings_fold
---

## How is the pane drawn?
- Folded rows (`pg_settings_fold()`, `ui/settings-fold-rows.md`) in this order: Site languages (`pgset-languages`), Automatic language redirect (`pgset-language-redirect`), Translation engines (`pgset-translation-engines`). Ids, field names, `languages.save.php` and the search words stay.
- Order, names, icons and lines: `includes/fn/languages_settings_fold.php` (`pg_languages_fold_order()`, `pg_languages_fold_face()`, `pg_languages_fold_<part>()`, `pg_languages_engine_rows()`, pure but for `lang()`). Test: `tests/settings_languages_fold_test.php`.
- The registry's section labels, which the settings search shows, are the rows' names (`tests/settings_integrations_fold_test.php`).

## What does each closed row say?
- Site languages: the source language by its panel-language name, then "also in English and German" (`pg_languages_fold_names()`: up to four names, then "A, B, C and 2 more languages"; its own key, as the shared "{var:1} and {var:2} more" counts people in Turkish, PR #14343); pill "1 not served" (gray) when a target is off; "Only Turkish: no other language yet" with no target.
- Automatic language redirect: "By browser language, then location" (or "only" / "By location only"), then "the home page only" or "every page", pill On; "Off" with no pill. On with no served target: "On, but no language is served", amber On pill, attention: the pane opens on it.
- Translation engines: "<ready engines> ready", from `pg_tr_engine_options()` minus By hand, then "Google Cloud Translation not connected" when no key is stored; no pill and no attention, as Google is one engine among several.
- A part whose upgrade has not run: "Waits for the database upgrade", attention.

## How is each row drawn open?
- Site languages and a language's drawer, after board B (#12398, #12423): `settings-languages-open-row.md`.
- Automatic language redirect and Translation engines: `settings-languages-redirect-engines.md`.

## What must a change of this pane never do?
- Change a field's name, id or value, a settings key, `languages.save.php` or what a save writes: a language is added, changed and removed by the pane's one Save; nothing is removed before Save.
- Change what a translated page's index policy does (`visitors/translation-index-verdict.md`) or an engine's choice order.
- Lose a card id, an anchor or a search word. The panel's own language is not set here (General, "Software Language").

## Which PRs built it?
- The fold #12322, Site languages opened #12341, the redirect and engines #12376, the row and drawer redrawn from the look's parts #12423. The scan's line on this pane (a double left edge, lower-case "ready") is gone.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/ui/settings-drawer-card-form.md
