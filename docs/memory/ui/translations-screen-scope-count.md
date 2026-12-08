---
name: translations-screen-scope-count
description: Translations screen (translations.php, translations.js): which rail counts a row's save moves on the screen, and why a page's count moves only for its own texts
---

## Which counts follow a save without a reload?
- Those `countState()` moves (`translations-screen-editor-rows.md`), and, through `rowState()`, the count of the page or group chosen in the rail: `.pg-tr-scope-done`, printed in the chosen rail row and in the phone's scope button.
- "All texts" (`.pg-tr-all-done`) and the chosen row's count are moved in every copy (`bumpAll()`): the rail and the phone's scope button.

## Which rows move the chosen page's count?
- Only a row marked `data-scope-own="1"`. A page's count is its own texts, owner types `page` and `page_seo` (`pg_tr_page_stats()`); its list also shows the shared components and menus it places (`pg_tr_page_owners()`), which it does not count. The screen reads the shown rows' own ones in one query.
- In a group every row is marked: the group's count and its list read the same owners.

## Why?
- Before 2026-12-08 the chosen rail row kept "0/9" beside a list that showed the text just saved as translated; only "All texts" moved, and on the phone only its first copy.

Related: docs/memory/ui/translations-screen-editor-rows.md, docs/memory/ui/translations-screen-frame.md
