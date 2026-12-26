---
name: workspace-text-fold
description: Turkish-aware case-insensitive search of the workspace (ws_fold(), ws_text_position(), ws_text_contains(), SQL helpers in commands.php): what folds, who calls it, why not mb_stripos()
---

## Why not mb_stripos() or mb_strtolower()?
Their mapping knows no language: `İ` becomes `i` + U+0307 and `I` becomes `i`, never `ı`. So "YILDIZ" never found "Yıldız", "ismail" never found "İsmail", "ışık" never found "IŞIK" (bug #3400, fixed for the searches in #3486).

## What is the helper?
- `ws_fold($text)` in `includes/workspace/commands.php`, next to `ws_lower()`, calls the panel lists' `pg_list_search_fold()` (loaded in every request): `İ`, `I`, `ı` become `i`, then `mb_strtolower()`. All four are one, so "ISTANBUL" finds "İstanbul" too.
- Every character maps to exactly one, so a position in the folded text is the position in the original: `ws_text_position($haystack, $needle)` returns that character offset (or `false`; an empty needle is 0), `ws_text_contains()` is its boolean.
- `ws_lower()` stays for what must keep `ı` and `i` apart (command names, sort order); a search uses `ws_fold()`.
- `bootstrap.php` does not load `commands.php`: who folds a text requires it (`workspace-files-apart.md`).

## Who calls it?
- Ctrl+K palette (`palette.php`): `ws_palette_snippet()` cuts its excerpt at `ws_text_position()`, the channel filter (name, topic) and the people filter (name, username).
- SQL: `ws_text_like_sql($column, $query)` (the plain `LIKE`, plus the column with `İ`/`ı` as `i` against `ws_fold()` for a word with an i letter) under every word of `ws_search_words_sql()` (`workspace-search-words.md`); `ws_search_like_sql()` (`pg_list_search_where()`'s three alternatives) in the Decision Timeline (`ws_timeline_where()`) and My Notes (`ws_notes_filter_sql()`).
- Channel board search (`channel_board.php`): message bodies, file names, pins, thread summaries.
- `ws_ref_search()` (`refs.php`): people and departments, and since #17646 every record kind, its names and titles through `ws_ref_search_like_sql()`; numbers, SKUs, e-mail and phone stay a plain `LIKE`.
- Tables file and note import (#3747): `wtable_import.php` keys for header deduplication, the status guess and choices, status label to key, the column match and the people map (`ws_wtable_import_people()` and the person lookup fold alike). Stored values keep their spelling.
- Tests: `tests/workspace_text_fold_test.php`, `tests/workspace_ref_search_fold_test.php`.

- Comparisons (#3500, part 2 of #3400): `ws_scheduled_compare()` in `scheduled.php` folds both sides for eq and neq (`ws_fold()`) and contains (`ws_text_contains()`): the Flows condition box, the derived "compare" value, scheduled record conditions. "AYDIN" is "Aydın", "İzmir" contains "izmir". Tests: tests/workspace_flow_site_numbers_test.php.

## What folds in the browser?
- `foldText()` in `workspace.js` (`window.PGWsKit.foldText`) lowers with `toLocaleLowerCase('tr')`, then folds `ı`, the U+0307 dot and ş, ğ, ü, ö, ç, â, î, û to plain letters, on both the typed and every compared text: slash-command and value pickers, the @ picker (departments, Claude, Pinegrap AI, MCP aliases, apps), the # picker (record prefixes) and the saved-reply ; list (`match()` in `workspace_replies.js`).
- People: `data/name-search-without-marks.md`
- The Flows screen (`workspace_flow.js`, `K.foldText`) folds the flow list search (`listMatches()`), the palette's box search (`paletteGroups()`) and the box people filter (#3978).
- Never `toLocaleLowerCase()` without a locale in a search: on a non-Turkish browser `İsmail` became `i̇smail`, so "@ism" found nobody; on a Turkish browser a typed `I` became `ı`, so "@AI" missed Pinegrap AI and ";iban" missed a shortcut stored as `ıban` (`ws_lower()`).
- Workspace Settings › MCP tool filter: `data-ws-mcp-tool` is written with `ws_fold()` and the inline script folds both sides with `window.pgFoldTR` (backend.src.js).
- Left as they are: the command-name match (`ws_lower()` rules keep ı and i apart) and `quickEditChanged()`'s keyword compare.
