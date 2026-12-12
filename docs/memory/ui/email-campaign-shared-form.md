---
name: email-campaign-shared-form
description: The e-mail campaign create and edit screens share includes/forms/email_campaign_form.php: its helpers, the read-only flag, what stays in the screens
---

## Where is the campaign form?
- `includes/forms/email_campaign_form.php` (gate `PG_FUNCTIONS_DIR`), loaded by `add_email_campaign.php` and `edit_email_campaign.php` with `require_once` after `init.php`. Done in #2925.
- No helper reads the database; `tests/email_campaign_form_test.php` renders them.

## Which helpers does it hold?
- `pg_email_campaign_card($title, $body)`: the full-width card every part uses (the screens also use it for create's contact-group card).
- The subject and body are the content card since MA5b #9426 (`campaign-content-step.md`); `pg_email_campaign_message_card()`, `pg_email_campaign_subject_row()` and `pg_email_campaign_format_row()` are no longer called by the screens, only by their tests.
- `pg_email_campaign_from_card($values, $readonly)`: from name, from address, reply-to. Create prefills `ORGANIZATION_NAME` and the user's address.
- `pg_email_campaign_schedule_card($start_time, $readonly, $enabled)` ("When to send"): `''` unless `email_campaign_job_enabled()` (or `$enabled`); a zero date is blank; read-only and blank prints "Immediately" (before #2925 that branch never ran). `$waits` (New Campaign): nothing goes out before "Ready to Send". Prints `get_date_time_picker_format() . pg_fields_script()`, no timepicker call (`bs6_timepicker_addon_test.php`).
- `pg_email_campaign_value_row()`: a read value as a value row (Edit's Recipients, an automatic To).
- `pg_email_campaign_purpose_card($purpose, $readonly)`: CAN-SPAM commercial/transactional as two choice cards in plain words ("What kind of message is it?", `pg_email_campaign_purpose_choices()`, `campaign-ease-round.md`); anything but `commercial` checks transactional.

## How are its headings named?
- Format choices and Purpose radios sit in `<fieldset><legend class="form-label fs-md">`; a fixed format and a read-only purpose print a `<div class="form-label">` heading, never a `<label>` without a field. Pinned by `tests/email_campaign_screens_names_test.php` with the screens' names (contact group radios, extra address, Status, BCC, body, `{var:1}%` progress).

## When is the form read-only?
- Edit sets `$readonly = ($status == 'complete')` and passes it to every helper: values print as `<p>` under a `<div class="form-label">` (no `<label for>` to a missing field), no form, no Save; title and heading read "View Campaign" (#5652).

## What does a save check?
- `pg_email_campaign_field_errors()`: Subject and From address required, From/Reply-to/BCC valid when given (BCC only when posted). `pg_email_campaign_allowed_value()`: status ready/paused/cancelled (`complete` only by sending), format, purpose. Create and edit refuse with `pg_email_campaign_field_errors_html()`; inputs carry `required` (#5415).
- `pg_email_campaign_start_time()`: a posted send time that is not a date and time is refused ("The send time is not a date and time. Pick it with the calendar or leave it blank."); blank is as soon as possible. Create added it in #14104 and draws the form again with the typed text; Edit Campaign lists it with its other refusals on the error page with Go back (#14108). Before, both stored the zero date, which the campaign job sends at its next run.
- Edit's Save bar and `</form>` sit after the `.row`, as on create: inside it they overflowed 4 px at 375 px.

## What stays in the screens?
- Create: the page_id single-value guard, the page and contact-group queries, the contact-group table, the entered address, Create, the whole save.
- Edit: the not-found guard, the role-3 owner check, status select, progress, profile and order boxes, body textarea or preview iframe, the to rows (manual/automatic as value rows, BCC a labelled field on automatic), Save, the UPDATE and the `send_to` redirect.
- Every query stays: `db_q_campaigns_visitor_report_test.php` counts add 13, edit 7.
