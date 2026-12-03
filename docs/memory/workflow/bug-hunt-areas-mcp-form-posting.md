---
name: bug-hunt-areas-mcp-form-posting
description: Bug hunt of posting forms through MCP (plan mcp-form-posting FP1–FP5, #13102, 2026-12-03): picture field upload type, the update's taken Title; what read clean, what was left
---

## What was the area?
- Posting forms through MCP as plan mcp-form-posting FP1–FP5 landed it (#12565 upload answers, #12583 the update, #12663 field facts, #12677 the record view, #12796 the reply route): `includes/api/resources/forms.php`, `form_reply.php`, `files.php` (`form_id`, `field`), `includes/fn/submitted_form_writes.php`, `includes/mcp/tools.php` and `prompts.php`.
- The hunt of 2026-12-02 (`bug-hunt-areas-forms-api-mcp.md`) had read the same routes; this one followed the pointers it was given: upload checks against the panel's, the update against the create, the reply's address and scope, a key without the scope, another form's record by id.

## What was fixed?
- A collection's image field took a PDF: `POST /files` holds a file filed for that field to pictures, but a file filed for another upload field sharing the folder passed `api_form_upload_file_refusal()`. It now checks the name's extension on an image field (`api-form-upload-answers.md`).
- The update renamed a record whose new Title's address another record used (a numbered address, 200), where the create and Edit Submitted Form refuse it; now 422 on `values` (`api-form-submission-writes.md`).
- `tests/mcp_blog_post_test.php` read "no guidance" on `products.list`, which carries "Guide: store." wherever the store is on; it reads `webhooks.list`, a route under no topic.

## What read clean?
- The size, name and content checks of `POST /files` with `field` against the screen's (`pg_upload_name_blocked()`, the server's file limit; the API takes only jpg, png, gif, webp and pdf, stricter than the screen).
- The update's stored rows against the create's (dates, rich text folding, numbers, choices, rows, required); revisions and restore by the record in the address; the reply's order of checks, its device-only rule, `forms:reply` in `api_owner_scopes()` and on the consent screen; MCP's `api_require_scope()` on every tool call; another form's record or file refused by `api_form_submission_owned()`, `api_form_rows_refusal()` and the file's records.

## What was left?
- A reply goes to `get_submitter_email_address()`: with no contact e-mail answer it is the submitter account's address, which for a record staff or the API made is the staff author's. Shared with the Reply card, which shows "To".
- A cover role on a text field (rss media holding an address): the `blog_post` road says to upload it with `field`, which only a file upload field takes.
- A key may be given "Reply to forms" and the tool is listed to it, though every call is 403, as with `ws_api_person_only()` routes.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-forms-api-mcp.md, docs/memory/api/api-form-upload-answers.md, docs/memory/api/api-form-submission-writes.md
