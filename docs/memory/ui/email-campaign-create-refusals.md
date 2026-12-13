---
name: email-campaign-create-refusals
description: New campaign and Edit Campaign: a refusal stays on the form with what was written (#10086, PR #10096; Edit PR #15301); Create stores the campaign paused and opens Edit Campaign (#10085, PR #10109)
---

## What does Create do?
- Owner (2026-11-17): poll 116. Create stores the campaign `paused` (never `ready`) and redirects to Edit Campaign (`edit_email_campaign.php?id=`) with the notice "The campaign was created and nothing has been sent yet. It goes out once Status is set to Ready to Send and saved." (#10085, PR #10109).
- Why: stored `ready` with an empty start time, the campaign job took it as due and it went out on its next run, before a test, a preview or a send time, which exist only on Edit Campaign.
- No new part on the create form. The API route and the flows' e-mail box keep passing their own status to `pg_email_campaign_insert()`.
- With the job off, Edit Campaign offers "Send Campaign" once the status is Ready to Send.

## How does New campaign show a refusal?
- On the form itself: the screen draws the form again in the same request with what was posted (subject, body kind, plain text, pasted HTML, page, contact group choices, extra address, sender, send time, purpose) and lists the refusals above it with `pg_email_campaign_refusals_alert()` (`includes/forms/email_campaign_form.php`, a `role="alert"` box). The pattern is the SMS campaign screen's (`edit_sms_campaign.php`).
- Refused on the form: subject, sender, reply-to, format, purpose; a send time that is not a date and time (`pg_email_campaign_start_time()`, drawn back as typed, PR #14104); an empty Plain text body (PR #14104); an empty pasted HTML; no page or a page id with no page ("Please select a page for the body of the campaign."); a page the user may not view (still logged); an invalid "Also send message to" address; no recipient.
- The field, body, page and address checks are shown together; the recipients are picked only when the rest is right. Nothing is stored before every check passes.
- Still the bare error page: the token check and "Query failed.".

## Why not liveform `mark_error()` with a redirect?
- The form's fields are plain markup, not liveform fields, so a marked error would show nowhere at the field; a redirect would also carry the whole posted body (a pasted HTML can be large) through the session.

## What did it fix?
- Before #10096 every refusal called `output_error()`: a bare page whose only button, "Back to the control panel", lost the written campaign (#10086).

## How does Edit Campaign show a refusal?
- The same way since PR #15301: the checks (subject, sender, reply-to, BCC, status, purpose, send time, test addresses) run before the form is drawn; a refused save sets `$refusals`, draws the form with what was posted (`if (!$_POST || $refusals)`), lists them with `pg_email_campaign_refusals_alert()` and stores nothing. `pg_email_campaign_field_errors_html()` is gone.
- Symptom before: a bare error page; every change typed on the form was lost.
- Still the bare error page on Edit: a pasted HTML that cleans to nothing, a design page the user may not view, a completed campaign.

Tests: `tests/email_campaign_form_test.php` (`test_email_campaign_refusals_alert`, `test_email_campaign_create_refuses_on_the_form`, `test_email_campaign_edit_refuses_on_the_form`, `test_email_campaign_create_stores_it_paused`).
