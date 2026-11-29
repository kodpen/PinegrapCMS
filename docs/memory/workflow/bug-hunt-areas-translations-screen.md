---
name: bug-hunt-areas-translations-screen
description: The bug hunt of the Translations screen (night of 2026-11-29, area 5): the faults fixed in the Activity drawer, the issues opened, what was read clean
---

## Which area was hunted?
- Architect, night of 2026-11-29 (`bug-hunt-areas-9.md`): the Translations screen after its TS1 to TS8 redraw. `translations.php`, `translations_action.php`, `assets/js/translations.js`, `includes/translate/screen.php`, `includes/translate/jobs.php`, `includes/translate/activity.php`, `includes/fn/translate.php`.

## What did the hunt fix?
- Activity drawer, "Failed texts": a text kept with inline tags showed its markup (`<strong>Free</strong> shipping`). The check read the format `html`, which the store never writes (`text` or `inline`). Now `pg_tr_activity_failed_source()` shows an `inline` text as its words.
- Activity drawer, "Open the text" of an update of the "Cookie window" group found nothing: it searched the whole-site list, which leaves the cookie window out (`pg_tr_owner_where()`). The `activity_job` answer now carries `text_group` (`pg_tr_activity_text_group()`), and the link searches in that group.

## Which issues were opened?
- None.

## What was read clean?
- The endpoint's actions and gates (page-only users' three calls, the token, the language check), save, status, approve, keep as in the source, clear, translate again, retry, the job loops (browser, server, queue) and their resume on load, the CSV export and import, the glossary save, its duplicate check and delete, the list's filters, search and paging, the rail and tiles' counts, the "Why?" reasons, a row's "Details".
- Seen and left as decided: "Translate on save" may be on for a browser engine, as the Languages and Translation card allows, though only a server or queue engine opens jobs on save (`pg_tr_auto_languages()`).

## What was not run?
- No database or browser: the fixes are tried by unit tests of their pure helpers (`tests/translations_activity_test.php`) and `node --check`.
