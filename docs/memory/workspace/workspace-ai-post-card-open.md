---
name: workspace-ai-post-card-open
description: Where a drafted post's card ("Draft · Post") opens: edit_submitted_form.php for a form draft, no button for a reader who may not open it, the old view_submitted_form.php 404 (#17368, #17377)
---

## Which address does "Open the post" use?
- A post drafted as a submitted form: the record's `preview_url` (`api_form_submission_preview()`), for a draft always `panel`: the absolute `edit_submitted_form.php?id=<record>`, the panel's one record screen, which opens a saved-but-not-sent record too.
- A published record with a public page: that page. A draft article page: `pg_page_edit_url()`, the page editor.
- The card and the document card's toast "Saved as a draft post." take the same `url` (`ws_ai_posts_write()`).

## Why did it answer 404?
- Until #17377 `api_form_submission_preview()` built `view_submitted_form.php?id=…`, a file the panel never had; neither the record's state nor the folder's access was the cause (#17368). Every API and MCP `preview_url` of kind `panel` was broken the same way.
- A card kept in a work file before the fix is drawn with `edit_submitted_form.php` (`ws_ai_posts_open_url()`).

## What does a reader who may not open it see?
- `ws_ai_posts_cards($file, $viewer)` asks `ws_ai_posts_reader_opens()`, the rule of `edit_submitted_form.php`: from Manager up, else the forms right and edit access (`pg_folder_edit_access()`) to the folder of the form's page.
- Refused: no button; Where still names the home; the line "Saved as a draft in Submitted Forms. It is opened there by someone who manages this form's records."
- Any address that is not a record screen (a page editor, a public page) keeps its button: that screen decides.

Tests: `tests/workspace_ai_posts_test.php` (`test_ws_ai_posts_open_url`, `test_ws_ai_posts_card_reader_may_not_open`), `tests/api_form_record_view_test.php`.
