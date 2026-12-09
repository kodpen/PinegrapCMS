---
name: bug-hunt-areas-custom-form-confirm-preview
description: Bug hunt of a classic custom form's confirmation screen, the field list for the product submit form and the product Preview Form screen (2026-12-08): three faults fixed, what read clean
---

## Which area and files?
- `get_custom_form_confirmation_screen_content.php` (the "custom form confirmation" page type, also drawn into HTML form e-mails with a form id), `get_custom_form_fields.php` (the field list `backend.src.js` asks for on a product's Submit Form settings) and `preview_form.php` (Preview Form of a product's form).
- Hunted in the PR `[iş] Bug hunt — a custom form's confirmation screen, field list and preview`.

## What was fixed?
- The Continue button's own label was escaped twice: a label "Q&A" read "Q&amp;A". `pg_cf_confirmation_continue_html()` (`includes/fn/custom_form.php`) escapes it once; an empty label is `lang('Continue')`.
- A File Upload field sent without a file, or whose file was deleted since, gave PHP warnings and an empty link to the site's home page. `pg_cf_confirmation_file_link_html()` shows nothing then.
- A Next Page in the Recycle Bin still drew a Continue button to a page the visitor cannot open; it gets no button now (`pg_recycle_page_binned()`), as the submit already shows the message for a binned next page (`designer/custom-form-email-and-confirmation-fallbacks.md`).
- Tests: `tests/custom_form_confirmation_screen_test.php`.

## What read clean?
- Another person's reference code: refused unless this session submitted it (`submitted_form_reference_codes`); an array `r` reads as none.
- Fields with "Hide This Field from Submitter" (`office_use_only`) and deleted fields are left out; values and labels are escaped, WYSIWYG values go through `pg_sanitize_rich_text()`.
- The `GROUP BY` with ungrouped columns runs: `core.php` sets `sql_mode` to ''.
- The new-account block hands the set-password link only to the submitter (`pg_cf_new_account_for_submitter()`); the panel and API paths that send the administrator's e-mail run in another session.
- `get_custom_form_fields.php`: signed out or without edit rights to the page's folder answers `[]`; an array `page_id` reads as 0.
- `preview_form.php`: needs a user with e-commerce access; a missing or unknown product is a 404 "Record not found."; texts go through `lang()`, the header escapes the title and breadcrumb.

## What was left?
- Nothing opened as an issue.
