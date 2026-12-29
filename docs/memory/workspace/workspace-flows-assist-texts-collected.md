---
name: workspace-flows-assist-texts-collected
description: A flow's list with "Translation missing" collects the texts of its pages or records itself before it picks them; what the Preview shows, the time limit, when the blog translation template is offered
---

## Why did "Complete missing translations" say "Nothing to do" with a new page there?
"Translation missing" (`ws_assist_tr_missing_sql()`) asks the collected texts (`translation_uses`). A save collects them only for a language set to translate on save, else somebody has the Translations screen look. On a site whose assistant writes the translations neither happens, so a new page or post had no text there and was never found.

## What happens now?
`ws_assist_list_start()` calls `ws_assist_tr_collect()` before the records are picked, when the box has that filter:
- records of a form: `pg_tr_scope_extract('records:<id>')`, all in one read (35 records: a few milliseconds);
- pages: `pg_tr_extract_page()`, the last changed first, for `WS_ASSIST_TR_COLLECT` (10) seconds; the rest keep what was collected before (53 pages: 0.5 s, 2026-12-28).
No engine is called: it only reads the site's own texts.

## Does the Preview collect too?
No: it opens at once and counts what is collected, so a page written since may join the run and not the Preview.

## When is "Translate and announce a new post" offered?
For a collection whose records a page's list includes in the translation (`pg_tr_record_forms()`). The texts of any other form are never translated on the site, so the flow would never find one.

Related: docs/memory/workspace/workspace-flows-assist-translations.md, docs/memory/workspace/workspace-flows-assist-new-records.md
