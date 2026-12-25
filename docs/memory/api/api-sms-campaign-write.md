---
name: api-sms-campaign-write
description: POST /campaigns/sms makes an SMS campaign draft, /campaigns/sms/{id} changes, holds or cancels it, /schedule releases it with the money mark; what the dry run counts
module: sms_campaigns
---

## Which calls write an SMS campaign?
- `POST /campaigns/sms` (`campaigns.sms.create`) makes a draft; nothing is sent. `campaigns:write`, no mark.
- `POST /campaigns/sms/{id}` (`campaigns.sms.update`, PATCH too) changes the name, text and groups; `status` `draft` holds it, `cancelled` cancels a scheduled or held one and stops one that is being sent. No mark.
- `POST /campaigns/sms/{id}/schedule` (`campaigns.sms.schedule`) releases it, now or at `send_at`, and is marked `moves_money`: every text costs the shop. A sign-in connection is never offered it over MCP (`api-plugin-scopes.md`).
- The release alone sits under `campaigns:sms`, the write-only row "Send SMS campaigns" beside Campaigns: given with the e-mail right, held by no key until its owner ticks it. Without it a key still drafts, changes and cancels.
- They run the screen's functions (`pg_sms_campaign_decide()`, `_save()`, `_cancel()`, `pg_sms_campaign_held_answer()`), so an answer of the API is an answer of `edit_sms_campaign.php`. The user role reaches only its own campaigns.

## Why does changing a scheduled campaign answer 409?
- The text and groups of a `ready` campaign are what its release agreed to pay for. Changed by the unmarked route they would release something else, so the call answers 409 `campaign_scheduled` until it is held (`status: draft`, in the same call or before). Its name can change.
- A held (`paused`) campaign becomes a draft when it is changed, as a save on the screen answers the hold.

## Which other answers are 409?
- `sms_not_set_up`: the release of a site without a sender identity or an SMS provider, dry run included, in the queue's words (`pg_sms_campaign_unsendable()`).
- `campaign_not_open`: a queued or cancelled campaign is changed, or one that is neither scheduled, held nor being sent is cancelled. `campaign_sent`: nothing is left to stop. `campaign_changed`: the campaign got another status between the read and the write.
- `pg_sms_campaign_save()` takes the status the caller read (`$read_as`) and writes only while the row still has it, so an unmarked change never lands on a campaign released meanwhile.

## What does the dry run of an SMS campaign answer?
- `pg_sms_campaign_rehearse()`: how many numbers would be written to, how many the checks refuse with the count of each reason, and the message as it is sent (footer included) with its encoding and parts. A GSM-7 text has 160 characters in one part and 153 in each of several, a Unicode one 70 and 67.
- `reach` is how many of `numbers` leave before the queued messages expire, at the queue's pace (`sms-campaign-pace.md`). For a draft, SMS not set up and a demo site are refusals with their own reason, as is a country the provider does not serve. A cancel answers `waiting`, the messages it would stop.
- `unreadable`: the contacts of the groups whose mobile number cannot be read, so that they get no message, from the screen's own `pg_sms_campaign_unreadable_pick()`; in no other count, 0 when there is none. A number only: who they are stands on the screen.
- The answer of a create, a change and a release has it too, as `unreadable` of the campaign. It is null in the list, which would read every group's contacts for each row, and for a cancelled campaign, as the screen says nothing there.
- It asks the same checks as `pg_sms_enqueue()`, for all numbers in batches, and writes nothing.

## Which country's rules apply to a recipient?
- The recipient number's own. An İYS refusal stops a Turkish mobile number (90 5…) only; a yes given on the site and no refusal are needed for every number.

Tests: `tests/api_sms_campaign_write_test.php`.

Related: docs/memory/api/api-sms-campaigns.md, docs/memory/platform/sms-campaigns.md, docs/memory/platform/sms-marketing-kind.md
