---
name: settings-languages-tidy
description: Plan: Site Settings › Languages and Translation as folded rows, a target language as one list row with its fields in a drawer, steps SL1 to SL4
priority: 6
---

## What is asked?
- Owner (2026-11-21): every old settings screen made modern. This pane is three open cards; a target language is a framed box of nine fields inside the first, so three languages fill two screens. The scan left "a double left edge, lower-case ready" (`settings-scan-findings.md`). Drawn: `ui/settings-last-panes-drawing.md`, boards A and B.

## What is there today? (`includes/settings/languages.php`, 427 lines, read 2026-11-28)
- `pgset-languages`: Source language; a box a target language (the switches "Served" and "Translate on save", a "Remove" tick, Name shown to visitors, Address prefix, Translation engine, Fallback engine, Search engines index, Number format, Date format); "Add a language"; the link to the Translations screen.
- `pgset-language-redirect`: the switch "Send visitors to their language", what decides the language, which pages are redirected, the fallback language.
- `pgset-translation-engines`: Google Cloud Translation's connect block (`pgsub-google-translate`), the attribution switch, the style note, the state lines of the browser engine, Pinegrap AI and Claude.

## What must it never do?
- Change a field's name, id or value, a settings key, `languages.save.php` or what a save writes: a language is added, changed and removed by the pane's one Save.
- Change what a translated page's index policy does (`visitors/translation-index-verdict.md`) or an engine's choice order.
- Lose a card id, an anchor or a search word; the panel's own language is not set here (General, "Software Language").

## Which rows, and what does each say closed?
- Site languages: the source language by name, then "also in English and German" (three names, then "and 2 more"); the pill "1 not served" when a target language is off; "Only Turkish: no other language yet" with none.
- Automatic language redirect: "By browser language, then location", then "the home page only" or "every page"; "Off". On with no served language it asks for attention: "On, but no language is served".
- Translation engines: the engines that are ready by name, then "Google Cloud Translation not connected" when it is not.

## How is Site languages drawn open? (board B)
- Source language, then "Target languages" as list rows: the code chip, the name, one line (the prefix, the engine with its fallback, "translated on save", the index policy when it is not the default), the pill "Served" or "Not served", "Edit".
- "Edit" opens the language's drawer (`pgset-lang-<code>`): the two switches, "Name and address", "Translation", number and date format under one fold; its fields carry `form=` and are saved by the pane's Save (`ui/settings-drawer-card-form.md`). "Done" closes it.
- "Remove language" in the drawer's foot sets today's remove field; the row then says "Removed when the settings are saved" with "Undo".
- "Add a language" stays a select with a quiet button, added on Save.

## How are the other two drawn open?
- Redirect: the switch, the two choices as `pg-seg`, the fallback language; the fields under the switch show while it is on and stay posted.
- Engines: Google Cloud Translation as a connect row; the other engines as value rows with the pill "Ready" or "Not ready"; then the attribution switch and the style note.

## Which steps? (one at a time; tests red first)
- SL1 (M) The fold: rows, lines and pills as pure functions in `includes/fn/languages_settings_fold.php` with its test.
- SL2 (M) after SL1: Site languages opened, the language drawer, the row's line as a pure function.
- SL3 (S) after SL2: the redirect and the engines opened; the scan's line deleted.
- SL4 (S) after SL3: close-out. `ui/settings-languages.md`, the survey's lines corrected, this file deleted.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/settings-last-panes-drawing.md, docs/memory/ui/settings-drawer-card-form.md
