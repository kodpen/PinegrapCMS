---
name: bug-hunt-areas-messages-sends
description: The bug hunt of Communication › Sends, its list and its figures (2026-12-05): four faults fixed, the Run now question left as #13748, what was read clean
module: messages_sends
---

## What was read?
- `messages_sends.php` (tiles, toolbar, Run now, notices, the recipients fold and its script) and `includes/fn/messages_sends.php` (each branch's SQL, filters, row, buttons, delete question, tiles, actions, fold, WhatsApp helpers), against the writers: `email_campaign_job.php`, `send_email_campaign.php`, `includes/fn/email_campaign_send.php`, `includes/fn/sms_campaigns.php`, `includes/fn/sms.php`.
- Test: `tests/messages_sends_hunt_test.php` beside `tests/messages_sends_test.php`.

## What did the hunt fix?
- An automatic campaign whose only recipient opted out (the job deletes the recipient, then marks the campaign complete) read "Queued · On the next run" for ever: its row now reads Completed.
- An automatic campaign made with a profile's delay read "On the next run" while the job waits for its start time: a waiting send's next time is now the later of `start_time` and the recipient's retry time.
- An SMS campaign's Delete asked "The campaign and its recipients will be deleted.", but `pg_sms_campaigns_delete()` keeps the texts it already queued, and they are sent: the question now says so.
- A campaign recipient the send gate stopped (bounced or complained, failed with no attempt) read Failed in the fold and on the automatic row; it reads Blocked, as the e-mail queue's suppressed row does (`pg_messages_sends_campaign_recipient_state()`).

## What was left, and why?
- Run now works the e-mail and SMS queues only, not WhatsApp: a paid call and a time budget, so behaviour: issue #13748.
- A failed WhatsApp message holding a switched-off offer key still shows Retry; the press is refused with the warning that says why. The row does not read `key_code_id`.
- A queued text past its expiry reads "On the next run" until the run marks it failed; Retry is already hidden.
- The Queued tile counts a scheduled campaign's waiting recipients: the tiles' rule ("a campaign's waiting recipients count as queued") does not tell scheduled apart, so it was judged decided.

## What read clean?
- Row ids and their parts, the filters and the address, every branch binding its values in order (the state expression's own "now" given again under a state filter), the role 3 keep to their own campaigns, the fold's owner check, the e-mail transport warning, the WhatsApp delivery and retry rules.

Related: docs/memory/platform/messages-area-sends.md, docs/memory/workflow/bug-hunt.md
