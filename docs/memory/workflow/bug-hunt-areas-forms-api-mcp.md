---
name: bug-hunt-areas-forms-api-mcp
description: Bug hunt of the forms API and the MCP form tools (2026-12-02): five faults fixed (kind choices, update checks, removed, consent line), what read clean, the screens opened, what was left
---

## What was the area?
- The forms API and MCP form tools as plan mcp-form-posting FP1–FP6 landed them, the record's `preview_url`/`preview_kind` (#12724) and the staff preview (RP1, #12788): create and update, field facts, `forms_record_view`, `visible`, the reply route, the `blog_post` prompt. FP7 (#12884) was open, so no plan or memory file it rewrites was edited.

## What was fixed?
- A reference, product or page choice field refused every record code, product id or page id: the create and update checked against `form_field_options`, but those kinds offer `pg_coll_kind_options()`. Now `api_form_answer_choices()` / `api_form_kind_choices()` (pure) in `includes/api/resources/forms.php`.
- The update wrote a collection number as sent ("twelve", "1,5") and a reference text box code the form lacks; `api_form_kind_answers()` (pure) runs the screen's `pg_coll_check_field()` rules and stores a number as `pg_coll_number_value()` does.
- The update emptied a required field of a complete record and completed a saved-for-later record with empty required fields; `api_form_update_required_refusal()` (pure) holds it to the Edit Submitted Form screen's rule.
- An update answering an upload field answered `removed` as a file name string: the deleted file's name had overwritten the filter's list.
- The applications consent screen's Forms row said writing only marks a record complete and fills text answers; it now says it adds, changes and deletes records with their answers and files.

## What read clean?
- `visible`, `preview_url`/`preview_kind` (panel for anything not live), `api_form_record_page()`, the reply route's order of checks, dry run and refusals, `POST /files` with `form_id` and `field`, the field roles and `publishes`, the `blog_post` road and its tool checks.

## Which screens were opened?
- On a sandbox at 1440 and 390 px: Applications, New application, Details and permissions (the Forms and Reply to forms rows), and Submitted Form. The sandbox starter has no designed record page, so "View on the page" was not reached.

## What was left?
- A required check of the update covers fields sent and, when completing, fields stored; the Title address name is still made unique by `update_submitted_form_address_name()` rather than refused.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/api-form-submission-writes.md
