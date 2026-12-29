---
name: command-palette
description: Panel search box (Ctrl+K): where the chips come from, how text is matched, why every key must be a string (the "503" crash), chips that open a dialog
---

## What is the box?
- `assets/js/pg_panel_search.js` on the shared search window (`search-window.md`): arrow keys, Enter opens the active line, the first one at once.
- First group "Screens and settings" (the chips of the notes beside this one), six lines and "Show all (n)", so the records stay in sight; under it "Best matches", the records in one list, each line with its kind (`kind` of the answer, `pg_panel_search_kind_names()`).
- Every `[data-pg-search-open]` and Ctrl+K open it, only where the header draws `#EnableSearch`. In the bar over a site page the page around it is sent to the address.

## Where do the chips come from?
- `pg_panel_backend_search()` (`includes/panel/search.php`) answers with `actions`: label, icon, url and `keys`. `pg_panel_search.js` matches the typed text against `keys` with `screenRank()` (rule in `command-palette-chips.md`, folded by `window.pgFoldTR()`). Gates: `command-palette-chips.md`.

## How are the results ranked?
- By `pg_panel_search_score()`, 20 at a time, in one fixed order so Load More never repeats or hides a result: `command-palette-ranking.md`.

## What is pgFoldTR()?
- One shared fold at the top of `backend.src.js`: `String(s).toLowerCase()`, every mark off (NFD, the U+0307 of a lowercased İ too), ı ł đ ø œ æ ß written i l d o oe ae ss. The palette, the Site Settings "Search in this page" filter (`initSettingsFilter()`) and the API applications filter (`api_settings.php`) use it.
- Before, a query starting with a capital İ ("İade", or a phone keyboard's capital first letter) matched no chip, and "denetim izi" hid the "Denetim İzi" settings card. Pinned by `tests/panel_turkish_fold_test.php`. Comboboxes fold through Bootstrap's `searchNormalize` instead (`pg-combobox.md`).
- Settings sections come from the registry (`pg_settings_categories()`, `includes/settings/registry.php`); their `keys` are `pg_settings_keywords()` over one translated comma list per section.

## Why must every key be a string?
- The matcher lower-cases each key. One number among them threw ("s.toLowerCase is not a function") and every typed search came back empty, chips and results alike.
- It started when the maintenance card listed "503" among its keywords: `pg_settings_keywords()` drops repeats through array keys, and PHP turns the key "503" into the integer 503. It now returns `strval`s (`tests/settings_keywords_test.php`), and `pgFoldTR()` reads `String(s)` so a stray number cannot stop the matcher again (#590).

## How does a chip open a dialog instead of a screen?
- What a line does runs once the window has closed (`choose()`), so one dialog gives way to the other: a settings line opens the settings dialog (`settings-modal-navigation.md`), "Keyboard Shortcuts" (address `#keyboard-shortcuts`) opens `window.pgShowShortcuts()` (`account-menu.md`).
- The bar over a site page has no settings dialog: the page goes to `welcome.php#settings/<pane>/<card>`.


## Where does focus go on Load More?
- Focus never leaves the field. Load More is the last line of the records (`more` of `search-window.md`); a failed page says why above it (`command-palette-records.md`). Pinned by `tests/panel_search_box_test.php`.


## Is a first and last name typed together found?
- Yes, the contact and their orders: `command-palette-full-name.md` (#17645).

## Which records may a result show, and how are they matched?
- `command-palette-records.md`.
