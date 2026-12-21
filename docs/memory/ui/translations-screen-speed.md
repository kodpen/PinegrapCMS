---
name: translations-screen-speed
description: Translations screen (translations.php) first draw: which figures share one read, what was measured (PF8), why translations_action.php has long requests by design, what is left
---

## Why was the screen slow?
- The problem reports showed `translations.php` slow on 48 of 49 hits (avg 2.7 s). Every count walked all of `translation_uses` joined to `translations`, and the screen ran one such count per target language for the language menu, four for the bulk dialogs, one per rail group, one for the list total and one for "Suspicious".
- The cost grows with the number of languages times the number of uses, so a site with many languages and the full key list paid it many times for one page of 100 rows.

## Which reads are shared now?
- Language menu: `pg_tr_languages_translated()` counts every other language's translations in one grouped query; the total is the selected language's (the texts are the same for every language).
- "Approve" and "Clear translations" dialogs: `pg_tr_scope_translation_counts()` gives the plain machine, all machine and all counts in one query (before, `pg_tr_review_all_count()` twice and `pg_tr_clear_count()` twice). Both functions stay for the actions.
- Rail groups: `pg_tr_group_stats()`, one query with a `CASE` per group; a group's owner types are its own.
- "Suspicious" tile: `pg_tr_language_stats()` returns `suspicious` with the scope's other figures.
- List total: `pg_tr_screen_known_total()` takes it from the scope's figures for "All", "Pending", "Machine" and "Reviewed" without a search; a search, "Suspicious" and "Keeping pages out of search" still count their rows. It holds because `translation_strings` rows are never deleted.

## What was measured?
- Sandbox, 6 target languages (5 served), 40,000 texts, 49,000 uses, 192,000 translations, 120 pages, opcache on, median of 5: first draw 0.53 s → 0.30 s; SQL 0.53 s → 0.23 s in 121 → 110 queries. Pending, machine, search, blocking, a group and a page each 40-50 % faster. All eight views gave the same HTML before and after (PR for PF8 of plan problem-report-faults).

## Why does translations_action.php have long requests?
- A save takes about 30 ms on the sandbox. The long ones are by design: "run" works a server engine's job 20 seconds at a time, and "update" scans the site in turns of 20 seconds (`pg_tr_update()`). The 18 s longest request fits these; they are not counted as faults.

## What is left?
- The "Keeping pages out of search" count (about 50 ms here) and the main list's ordered read (about 25 ms) still walk the scope's uses; `pg_tr_page_stats()` about 20 ms.
- Without opcache, `pg_tr_engines()` loads the Workspace bootstrap through `pg_ai_state()` and `pg_tr_claude_state()` even when the Workspace is off (about 190 ms on PHP's built-in server); with opcache it is a few ms. Not changed: the two state functions belong to the engines.

Related: docs/memory/ui/translations-screen-overview.md, docs/memory/platform/performance-monitor-cost.md
