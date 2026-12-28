---
name: form-app-saves
description: The line in the audit trail that a form record's save leaves when no person typed its words (application, assistant, list import, a design's sample), and from when on its absence proves something
module: form_app_saves
---

## Why is there a line?
- A post counts as the site's own text only when nothing but staff (or the Site keeper) wrote it, and the `forms` row alone does not say who did.
- `includes/fn/form_app_saves.php`: `pg_form_app_saved($form_id, $reference_code, $app)`, audit action `saved_by_app` on `submitted_form`. Written by the three Site API handlers that write a record (create, update, restore of a revision), so also by MCP, a connected account, `draft_post` and the flow box that writes a post; and by both ways a design brings sample records.
- A list import has one line a run (`pg_form_import_kept()`, action `import` on `form_records`, the form's page): `pg_form_import_spans()` gives the times. The site importer needs none, `import_items` names each record.
- An import without the preview keeps its mark in the run's head (`run`, as the products import), so one that was cut off goes on under it. It had none: every such import into a form renewed one line, whose time reached from the first to the last, and wrote a warning into the error log. (#22878)
- A later save by staff takes no line away: they may have changed a comma, so the record stays one an application wrote.

## Does it fill the trail?
- One line a record, renewed by the next save (its `created_at` moves), and one a run of an import.

## What does a missing line prove?
- Nothing before `pg_form_app_saves_since($now)`: the row `form_app_saves_since` of `config_text`, set by the first question an hour ahead; not before the trail's oldest line, nor before its retention. A line that could not be written clears the row, so the time begins anew.

## Which writers are there?
- `form_app_saves_test_writers()` in `tests/form_app_saves_test.php` lists every place that writes `form_data`, with who stands behind it; the test is red when a new one appears.
- Not told apart: words an assistant suggested in the edit screen or that staff pasted, saved by a person there.

## Who asks?
- The Site keeper, for posts only staff or it wrote: `docs/memory/workspace/site-keeper-site-text.md`.

Related: docs/memory/core/audit-trail-writers.md, docs/memory/core/audit-trail-screen.md
