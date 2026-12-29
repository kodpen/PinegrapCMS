---
name: application-review-correction-link
description: A not eligible application entry's correction link (AR4, V4): sent from the submitted form's Application card, application_fix.php with the named fields, the re-check, until the programme closes
module: application_jurors
---

## How is it sent?
- The submitted form's "Application" card (`pg_application_entry_card()`), on a not eligible entry while the programme is open (status 1): "Send a correction link", then "Send the correction link again". A press, never automatic.
- `pg_application_fix_send()`: fields = those the eligibility reasons name, each once (`pg_application_fix_fields()`); a random 64-hex token, its sha256 in `application_entries.fix_token_hash`, the names in `fix_fields`. A new link replaces the old. Mailed to `get_submitter_email_address()`, with the field labels and the closing time on the site's clock (a member of staff in Tokyo once mailed an applicant a last day one day late, in JST; #23279); `audit_log` line `fix_link` on the entry.

## What does the page show?
- `application_fix.php?t=<token>`, in `waf_sensitive_scripts()`, no sign-in, a secure card titled with the form's name: the reasons, then only the named fields open (text; a single pick list or radio as a select; a pick list with `form_fields.multiple` as a multiple select with the stored answers chosen; a check box group as ticks; a file upload). "Only these answers can be changed".
- Not the form's own page, as the desk was first described (`application-review.md`): drawing the site form with all but some fields locked is a change to the custom form's renderer, left out of AR4.
- States (`pg_application_fix_link_state()`): `invalid` (404), `done` (the entry is eligible or let in), `decided` (410, a decision is recorded on it; until #16687 the link still corrected a declined entry into eligible), `expired` (410: programme not open, or its `closes_at` passed), `open`.

## What does saving do?
- Which fields keep several answers? A check box group and a multiple pick list keep every allowed answer, one `form_data` row each as the site form stores them; a single pick list, a radio button and a text box keep one (`pg_application_fix_input()`, `pg_application_fix_field_multiple()`). Until #16687 every field took every value posted; #16687 then cut a multiple pick list to its first answer too, fixed by #16725.
- `pg_application_fix_save()`: a choice outside the field's options is dropped; the field's `form_data` rows are replaced, the new ones written before the old go (a refused write keeps the old and says "Your corrections could not be saved", #23443); a file is placed as `custom_form.php` does (`pg_cf_place_upload()`, a `files` row in the field's upload folder). `forms.last_modified_timestamp` is touched.
- The file an upload replaces goes, row and disk, unless something still names it, the record's History too (`pg_submitted_form_forget_replaced()`).
- A file over `post_max_size` empties the body: the form's address carries the token too, and the page says the file was too large.
- Every upload is checked before anything is written, as the site form does (`pg_application_fix_upload_refusal()`: a blocked name, a file PHP refused); a refusal saves nothing (#13880).
- The entry is checked again (`pg_application_eligibility()`): eligible 1, or 2 with the new reasons, never on a decided entry; `audit_log` line `fix` with the field names written (`fields`). Its category is read again from the answers (`pg_application_fix_category()`), so a corrected category answer moves it to that pool (#13880). The link is not spent: a still failing entry is corrected again until the close.

Related: docs/memory/core/application-review-programme.md, docs/memory/core/application-review-jurors.md
