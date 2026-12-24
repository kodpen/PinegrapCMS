---
name: api-sms-campaign-write
description: POST /campaigns/sms makes an SMS campaign draft, /campaigns/sms/{id} changes, holds or cancels it, /schedule releases it with the money mark; what the dry run counts
module: sms_campaigns
---

## Which calls write an SMS campaign?
- `POST /campaigns/sms` (`campaigns.sms.create`) makes a draft; nothing is sent. `campaigns:write`, no mark.
- `POST /campaigns/sms/{id}` (`campaigns.sms.update`, PATCH too) changes the name, text and groups; `status` `draft` holds it, `cancelled` cancels a scheduled or held one and stops one that is being sent. No mark.
- `POST /campaigns/sms/{id}/schedule` (`campaigns.sms.schedule`) releases it, now or at `send_at`, and is marked `moves_money`: every text costs the shop. A sign-in connection is never offered it over MCP (`api-plugin-scopes.md`).
- They run the screen's functions (`pg_sms_campaign_decide()`, `_save()`, `_cancel()`, `_stop()`, `pg_sms_campaign_held_answer()`), so an answer of the API is an answer of `edit_sms_campaign.php`. The user role reaches only its own campaigns.

## Why does changing a scheduled campaign answer 409?
- The text and groups of a `ready` campaign are what its release agreed to pay for. Changed by the unmarked route they would release something else, so the call answers 409 `campaign_scheduled` until it is held (`status: draft`, in the same call or before). Its name can change.
- A held (`paused`) campaign becomes a draft when it is changed, as a save on the screen answers the hold.

## What does the dry run of an SMS campaign answer?
- `pg_sms_campaign_rehearse()`: how many numbers would be written to, how many the checks refuse with the count of each reason, and the message as it is sent (footer included) with its encoding and parts. A GSM-7 text has 160 characters in one part and 153 in each of several, a Unicode one 70 and 67.
- It asks the same checks as `pg_sms_enqueue()`, for all numbers in batches, and writes nothing.

## Which country's rules apply to a recipient?
- The recipient number's own. An İYS refusal stops a Turkish mobile number (90 5…) only; a yes given on the site and no refusal are needed for every number.

Tests: `tests/api_sms_campaign_write_test.php`.

Related: docs/memory/api/api-sms-campaigns.md, docs/memory/platform/sms-campaigns.md, docs/memory/platform/sms-marketing-kind.md
