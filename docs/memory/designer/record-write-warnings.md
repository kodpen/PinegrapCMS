---
name: record-write-warnings
description: The Preview side panel's "Warnings for this post" (RW5 of record-write-on-page): what is checked, on which values, the words, when it rechecks, what a click marks
module: record_edit, seo_draft
---

## What is it?
- Board W3 line 4 of `record-write-on-page-drawing.md`: under "Fields not on this page" in `#pg-re-side` (`side()`, `warnHtml()` in `style_designer_recordedit.js`), a section in the warning tint: the count in the head, one line per issue, "No warnings." when none, "Checking…" before the first answer, "The warnings could not be checked." on a failure.

## What is checked, on which values?
- `api.php` `record_edit_warnings` (`pg_rec_edit_warnings()`, `includes/fn/record_edit.php`; write false, so no page cache dirtying), rights as the read (`pg_rec_edit_rights()`).
- The body: the Preview document's body with the framed edits in it, the editor's own parts (`[id^="pg-pv"]`, `[id^="pg-re-"]`) and scripts but JSON-LD left out (`bodyHtml()`). Judged by `pg_seo_analyze_html()` in fragment mode, as the editor's SEO check judges markup it holds: the head's tags belong to the page, not the post.
- The head: the Preview's title with the stored record title replaced by the unsaved one (`pg_seo_record_draft_title()`, titles from `pg_rec_edit_title()`). The Preview's document carries an empty title, which then reads as the record's title, as the record page's head prints it.
- The description from the first RSS description field with its unsaved value (`pg_rec_edit_rss_text()`), else the Preview head's. A draft's staff head has no description, so a draft without a description field reads "Description is empty".
- The meta half: `pg_seo_evaluate_meta()` on `pg_seo_record_entity()`, as the record pass (`visitors/seo-record-pass.md`); the slug is the address field's unsaved value when it holds one (`pg_rec_edit_warn_address()`), else `forms.address_name`, else the reference code (a record reached by `?r=`; with '' the slug check read "Catalog name is empty"). Uniqueness sees no other record, as in the pass.
- Unsaved values: the counted changes with their base, read by `pg_rec_edit_changes()`, applied by `pg_rec_edit_draft_fields()`. Nothing is stored.

## In whose words?
- `pg_seo_record_warnings()` (`includes/fn/seo_draft.php`): a meta check not `ok` worded by `pg_seo_check_label()` (fail = error, warn = warning), a structure finding by `pg_seo_issue_label()`; errors, warnings, notices, checks before findings.

## When is it checked again?
- At once on each new Preview document (switch on, the redraw after a save or a publish: `frame()`), 700 ms after a change, a discard or "Keep theirs". An answer overtaken by a later ask is dropped (`R.warn.seq`); only the section is redrawn, so the focused control keeps its focus.

## What does a click on a line do?
- A line names a role: title codes and `h1_equals_title` the RSS title field, description codes the RSS description field, `slug` the address field. Its frame is scrolled to and focused (the tag names it; the sheet closes under 900 px), else its panel row gets an amber outline and its control the focus. A line with no field is not a button.

## Which test guards it?
- `tests/seo_draft_test.php` (`test_seo_record_draft_title`, `test_seo_record_warnings`), `tests/record_edit_test.php` (draft fields, RSS text, the action), `tests/record_edit_preview_test.php` (`test_record_edit_preview_warnings`).

Related: docs/memory/designer/record-write-fields-panel.md, docs/memory/designer/seo-check-draft-render.md, docs/memory/visitors/seo-record-pass.md
