---
name: campaign-month-hunt
description: Bug hunt of a month of e-mail and SMS campaigns (2026-12-25): picked at the send, a colleague's schedule, half sent, corrections, SMS counts, API and assistant, events
module: sms_campaigns, email_campaign_send, email_campaign_pick, campaign_hold
---

## What was followed?
- On a sandbox with a local mail catcher and made SMS outcomes: a group filled by rules and one kept by hand, a colleague who schedules and loses the right, a campaign held and taken over, stopped half way, a correction, SMS campaigns, the Site API, the assistant's change, events across the clock change.

## What was fixed (#20563)?
- A run longer than fifteen minutes mailed recipients the next run had taken (50 mails to 29 people), and a pause did not stop it: `core/email-campaign-send-claims.md`.
- An SMS campaign whose job was cut off while queueing left the rest out and read "0 queued": `platform/sms-campaigns.md`.
- `pg_email_campaign_insert()` reused `$values`, so the pick marks of a transactional campaign were written as for a commercial one (an opted-out customer of a hand-kept group lost their place) and each create wrote a PHP warning.
- The assistant's "ready" on a campaign more than a day late: held again by the next run (`platform/campaign-hold-late.md`).
- An SMS campaign read "0 sent" a week later (`platform/sms-campaign-pace.md`); the Site API counted expired messages as waiting or failed and gave nothing for a stopped one (`api/api-sms-campaigns.md`).
- Pasted HTML lost the address of links by path such as `/shop` (`designer/campaign-email-body-mail-pass.md`).
- The dry run of `POST /campaigns` passed a campaign with nobody to go to (`api/api-campaign-create.md`).
- Fixed with it: the Twilio help said a number without a country code is Turkish (#20574).
- Who unticked one list and had just met the rules of the campaign's other group was picked, then dropped at the send (#20573): `core/email-campaign-pick-at-send.md`.
- Tests: `tests/campaign_month_hunt_test.php`.

## What was tried and is right?
- The pick at the send against people who joined, left, unsubscribed, were deleted or typed; the hold for a lost right, a disabled and a deleted account, its bell, and the owner's Send now; the rest after a hold goes to nobody twice.
- A correction: only those who got the first, less who opted out, bounced or were deleted. An address the server refuses is given up after six attempts and counted apart.
- Names with quotes, tags, `$1` and emoji, an empty name with its `[[…||…]]` block, in subject, sender and body.
- A weekly event over the March clock change; its end moved, made all-day, fewer dates, deleted.
- SMS: Turkish letters count as UCS-2, one message a number, a German number read by its contact's country, unreadable ones counted alike on screen and in the API.

## What was left?
- After 30 days the expired messages leave the queue as well, so "queued" counts them again; no column keeps their number.
- Read in the code only: a flow's e-mail to a group, and Try. Not tried: a real SMS provider, İYS.

Related: docs/memory/platform/email-campaign-report-hunt.md, docs/memory/platform/sms-campaigns-hunt.md, docs/memory/core/audiences-hunt.md
