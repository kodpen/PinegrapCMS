---
name: api-form-upload-answers
description: An upload field answered over the API and MCP: POST /files with form_id and field, then {name, file_id} on create and update; refusals, the screen's write and removal, file_id and url
module: submitted_form_writes
---

## How is a file sent for an upload field?
- In two calls. `POST /files` with `form_id` and `field` (the upload field's name) files the file in that field's upload folder with `files.attachment = 1`, as the screen files its uploads. Then `{name, file_id}` goes in `values` in place of `value` (`api_form_upload_answer()`, pure).
- An image kind field (`pg_coll_field_kinds()`) takes jpg, jpeg, png, gif, webp; any other upload field those and pdf (`api_files_form_field_types()`, a list of its own: the office files and text `POST /files` takes for pages are refused here). The size, name and content checks of `POST /files` stay in front.

## What is refused?
- 422 on `values`: `value` on an upload field, `file_id` on any other field, an id that is no positive integer, two answers to one field.
- A file not in the field's upload folder as an attachment, one another record or field names (or a second field of the same call), and below the manager role one uploaded by someone else (`api_form_upload_file_refusal()`, pure).
- On a collection's image field, a file whose name is not jpg, jpeg, png, gif or webp, though filed for another upload field sharing the folder (#13102): `pg_coll_check_field()` reads only a screen's upload, so a PDF reached a picture field before. The callers pass `pg_coll_field_kinds()` to `api_form_upload_files_check()`.
- A signature field, with its own sentence: it is drawn by a person.

## How do the create and the update write it?
- The create hands the file to `pg_submitted_form_create()` as `$files[field id] = {name, file_id}` (`pg_submitted_form_given_file_id()`): the form_data row names the file as a screen upload does, with no copy and no second insert. The required check reads the same entry.
- The update takes `file_id`, and `file_id` null to empty an optional field; emptying a required one is refused, as the screen offers no removal there.
- It writes by `pg_submitted_form_set_upload()`: the old file goes as on Edit Submitted Form (`pg_submitted_form_remove_upload()`, which the screen calls too: the files row and the file on the disk deleted, the field's form_data rows replaced by one). The same id sent again changes nothing; a deletion is logged.

## Dry run, leftovers, the answer, MCP?
- `dry_run` runs every check, the file rows included, and writes nothing. A file uploaded before stays, as any API upload; one no record ever names stays in the folder, and nothing sweeps it yet.
- Each value of a FormSubmission carries `file_id` and `url` (the file's address by name, `api_form_value_file_url()`; null without a file). `get_file.php` serves it only to people who may see the record.
- MCP: the guidance line of `forms_submission_create` and `forms_submission_update` names `files_create` and `{name, file_id}` (`pg_mcp_tool_guidance_own()`).
- Not shown without a database: the file row and the record's row written together; the tests hold the pure parts and the call order.

Tests: `tests/api_forms_test.php`, `tests/mcp_blog_post_test.php`, `tests/submitted_form_form_test.php`.

Related: docs/memory/api/api-form-submission-writes.md, docs/memory/api/api-file-endpoints.md
