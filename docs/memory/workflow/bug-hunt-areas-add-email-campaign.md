---
name: bug-hunt-areas-add-email-campaign
description: Bug hunt of New campaign › E-mail (add_email_campaign.php, 2026-12-06, PR #14104): an unparsable send time and an empty plain text body refused, #14108 opened for Edit Campaign, what read clean
---

## What was read?
- `add_email_campaign.php` with its helpers: `includes/forms/email_campaign_form.php`, `includes/fn/email_campaign_create.php` (recipient pick, insert, design body), `includes/fn/email_campaign_recipients.php` (counts, the no-group note), `includes/fn/campaign_content.php` (body kinds, content card, preview script), and the API's create route for comparison.

## What did it fix? (PR #14104)
- A send time typed that is not a date and time (`next friday`, `31.02.2026 10:00`) was stored as the zero date, which the campaign job reads as due at once: the schedule was lost without a word. `pg_email_campaign_start_time()` checks it; the form refuses it ("The send time is not a date and time. Pick it with the calendar or leave it blank.") and draws the typed text back (`pg_email_campaign_schedule_card()`'s `$typed`). A date alone is refused too; a past time is taken.
- A Plain text body left blank was stored and, once ready, mailed an empty message to every recipient; it is refused with "Type the e-mail body.", as an empty paste already was.

## What was left?
- Edit Campaign wrote the send time with no check, the same fault: issue #14108, fixed there with the same helper (`ui/email-campaign-shared-form.md`).
- "Also send message to the following e-mail address" is not trimmed on the screen (the API trims it), but the field's e-mail input mask keeps spaces out, so nobody meets it.
- A contact group's count counts contacts, so two contacts sharing an address count twice while the campaign mails the address once; a count, not a send fault.
- No screen passes values in the address but `page_id` (a page drawn chosen, refused silently when the user may not view it); there is no "custom form's submitters" recipient on this screen.

## What read clean?
- What a refusal keeps: subject, body kind, plain text, pasted HTML, page with its preview and edit link, group choices, extra address, sender, purpose (`ui/email-campaign-create-refusals.md`).
- Recipients: included less excluded, opted-in only for commercial with the subscription group's own opt-in, groups the user may not reach skipped, the typed address kept even in an excluded group (named by hand, `bug-hunt-areas-mail-campaigns.md`).
- The page check (no page, a missing page, a page the user may not view, logged), Create stored paused and opening Edit Campaign, array-posted fields read as blank.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/email-campaign-create-refusals.md
