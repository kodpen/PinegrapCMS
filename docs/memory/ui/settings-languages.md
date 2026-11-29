---
name: settings-languages
description: Site Settings › Languages and Translation as folded rows: each row's closed line and pill, a target language as a list row with its drawer
module: languages_settings_fold
---

## How is the pane drawn?
- Folded rows (`pg_settings_fold()`, `ui/settings-fold-rows.md`) in this order: Site languages (`pgset-languages`), Automatic language redirect (`pgset-language-redirect`), Translation engines (`pgset-translation-engines`). Ids, field names, `languages.save.php` and the search words stay.
- Order, names, icons and lines: `includes/fn/languages_settings_fold.php` (`pg_languages_fold_order()`, `pg_languages_fold_face()`, `pg_languages_fold_<part>()`, `pg_languages_engine_rows()`, pure but for `lang()`). Test: `tests/settings_languages_fold_test.php`.
- The registry's section labels ("Site Languages" and the rest) are unchanged; the rows' names are in sentence case.

## What does each closed row say?
- Site languages: the source language by its panel-language name, then "also in English and German" (`pg_languages_fold_names()`: three names, then "and 2 more"); pill "1 not served" (gray) when a target is off; "Only Turkish: no other language yet" with no target.
- Automatic language redirect: "By browser language, then location" (or "only" / "By location only"), then "the home page only" or "every page", pill On; "Off" with no pill. On with no served target: "On, but no language is served", amber On pill, attention: the pane opens on it.
- Translation engines: "<ready engines> ready", from `pg_tr_engine_options()` minus By hand, then "Google Cloud Translation not connected" when no key is stored; no pill and no attention, as Google is one engine among several.
- A part whose upgrade has not run: "Waits for the database upgrade", attention.

## How is Site languages drawn open?
- Source language, then "Target languages" as list rows: the code in a gray monospace pill, the name, one line (`pg_languages_target_line()`: "/en/ · Claude, then Browser engine · translated on save", the index policy only when not "Reviewed texts only"), the pill "Served" or "Not served", "Edit".
- "Edit" opens the drawer `pgset-lang-<code>` (`pg_settings_drawer()` into `$pg_settings_modals`): the switches Served and Translate on save with their help, "Name and address", "Translation", then number, date and og:locale under one `<details>` "Number and date format". Its boxes carry `form=` and post with the pane's Save (`settings-drawer-card-form.md`); "Done" closes it.
- "Remove language" in the drawer's foot ticks the row's hidden `languages[<code>][remove]` box, which stays in the row so `pgConfirmTicked()` (it reads the form's descendants only) still asks before the save. The row then says "Removed when the settings are saved" with "Undo".
- "Add a language" is the select with a quiet plus button that submits the pane's Save.
- A refused prefix or og:locale opens its language's drawer with the field marked and focused, on the page and in the dialog, though `languages.save.php` names no drawer: the drawer is found from the field (`settings-drawer-card-form.md`).

- The redirect and engines rows opened: `settings-languages-redirect-engines.md`.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/ui/settings-drawer-card-form.md
