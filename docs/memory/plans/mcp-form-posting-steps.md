---
name: mcp-form-posting-steps
description: Plan mcp-form-posting, FP1 (an upload field answered with a file id, create and update) and FP2 (the update writes multi-choice, date and time fields; the answer says what the filter removed)
---

## Where is the plan?
- `mcp-form-posting.md`; the writes today: `api/api-form-submission-writes.md`, `api/api-form-rich-text-in.md`; files: `api/api-file-endpoints.md`.

## FP1: how is an upload field answered?
- Today `api_form_submission_answers()` refuses a file upload field ("takes a file or a drawn signature and cannot be sent through the API"), so a collection's image field, a blog's cover, stays empty.
- The file comes first, as a post's pictures do: `POST /files` with `form_id` and the new `field` (the upload field's name). It is then filed in that field's own upload folder and held to that field's rules: an image kind (`pg_coll_field_kinds()`) takes only the picture types, any other upload field what the screen's upload takes for it. Without `field` the route is as today.
- The answer is `{name, file_id}` in `values` in place of `value`. Refused: a file that is not in that field's upload folder, one the key's owner may not read, `file_id` on a field that is no upload, `value` on one that is, two files on one field.
- The create hands the file to the write the screen uses (`pg_submitted_form_create()`), which takes an uploaded file's id where the screen stores `$_FILES` (`pg_submitted_form_store_upload()`): the record names the file exactly as a screen upload does. No second insert.
- The update takes `file_id` too and `file_id` null to empty the field, by the Edit Submitted Form screen's own path. A file a record no longer names is left as the screen leaves it; the step says in its memory what that is.
- A signature field stays refused, with a sentence of its own.
- `dry_run` checks all of it and writes nothing; the file uploaded before stays, as any API upload.

## FP1: tests
- `tests/api_forms_test.php`: each refusal; an image field with a picture and with a PDF; create and update; emptied; the FormSubmission answer names the file (`file_id`, `url`) for an upload field.
- MCP: `forms_submission_create`'s guidance line names the two calls (`pg_mcp_tool_guidance_own()`), and `tests/mcp_blog_post_test.php` holds it.
- Could not be shown without a database: the file row and the record's row together. The PR says so and names what a sandbox run showed.
- Memory: `api/api-form-submission-writes.md`, `api/api-file-endpoints.md`.

## FP2: what may the update write?
- Today `api_form_field_updatable()` lets text box, text area, e-mail and a single-answer choice through; a post's categories (a check box group) and its date cannot be corrected.
- After it: every field the create writes: a check box group and a multiple pick list (the name once a choice; sent at all, the field's choices are replaced by what was sent; sent with an empty value, cleared), date (`YYYY-MM-DD`), time (`HH:MM`), with the create's own checks, and FP1's uploads.
- The create's pure check and the update's become one function; no second list of what a kind takes.
- A record's revision is written as the screen's save writes it (`api/api-form-submission-revisions.md`).

## FP2: what was removed from rich text?
- `api_form_html_answer_in()` knows what `pg_sanitize_rich_text()` took out. The create's and the update's answer gain `removed`: a list of `{field, tags, attributes, images}` (names counted, never the removed text itself), empty when nothing was.
- With `dry_run` the same list comes back, so an assistant corrects its HTML before it writes.
- Tests: a body with a `class`, a `script`, an image from another host and a clean one; the list by field; the rehearsal.
- Memory: `api/api-form-rich-text-in.md`.

Related: docs/memory/plans/mcp-form-posting.md, docs/memory/plans/mcp-form-posting-steps-2.md
