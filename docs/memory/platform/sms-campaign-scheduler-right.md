---
name: sms-campaign-scheduler-right
description: A scheduled SMS campaign is sent with the right of the person who scheduled it; without that right it is held (paused with a reason) until a person with the right sends it or schedules it again
module: email_campaign_right
---

## Whose right does a scheduled SMS campaign ask when it is sent?
- A scheduled campaign is sent with the right of the person who scheduled it, the rule of the e-mail campaigns (architect, 2026-12-25): `pg_sms_campaign_sender_refusal()`.
- Asked, by the functions the e-mail side asks: the account and the campaign right (`pg_campaign_sender()`, one right for both channels), for a role 3 user their own campaigns only and the included and excluded groups (`pg_campaign_user_role_refusal()`). An SMS campaign has no page and no campaign whose people it takes. A deleted group asks nothing.

## Who scheduled it?
- Whoever saved it last: `sms_campaigns.updated_by`, else `created_by`. The screen, `POST /campaigns/sms/{id}` (a new name of a scheduled one too), its `/schedule` and "Send now" write it; through the API it is the application's owner.
- A new writer that is not a person's act leaves `updated_by` alone.

## Where is it asked?
- Once, when it falls due: `pg_sms_campaigns_run_due()` asks before the late check and before a campaign is claimed (`pg_sms_campaigns_hold_without_right()`; the loop both channels share is `pg_campaigns_hold_refused()`).
- A right that cannot be read holds nothing: that run queues no campaign and the next one asks again.
- A queued campaign is not asked again: its messages are in the SMS queue.

## How is it held?
- `status = 'paused'` and the reason in `config_text`, `sms_campaign_held_<id>`: `deleted`, `disabled` or `no_right`. The name differs from the e-mail side's `campaign_held_<id>`, because the two tables number their campaigns apart. One paused for being late has no reason row.
- One bell and one Site Log line. It never goes by itself when the right comes back.
- Sent now, saved, cancelled or deleted, the bell and the reason go (`pg_campaign_held_clear('sms', …)`); each run prunes what is left (`pg_campaign_held_reasons_prune('sms')`).

## What is shown?
- Campaigns list: "On hold" with the reason. Edit SMS Campaign: the reason with "Send now" and "Cancel"; a reader who may not send it gets no "Send now" and a posted one is refused.
- API: `held_reason` on SmsCampaign, null for one that is too late. MCP and Pinegrap AI read it too.

## What is said when it is saved?
- Edit Campaign and Edit SMS Campaign save a scheduled campaign of a person who may not send it and warn at once that it will be put on hold (`pg_campaign_save_refused_text()`), on the campaigns list. With the e-mail job off nothing is put on hold, so only the missing right is said.
- A save of an SMS campaign keeps the saved groups the screen does not offer to that person (`$kept` of `pg_sms_campaign_decide()`), so that an excluded group stays excluded.

## What happens to campaigns scheduled before the upgrade?
- Nothing is changed by the upgrade: each is asked at its time like a new one, and the table has named its last writer since it exists. One that may not go is paused, never lost; the claim (`ready` to `queued`) still lets none go twice.

Tests: `tests/sms_campaign_right_test.php`.

Related: docs/memory/core/email-campaign-scheduler-right.md, docs/memory/platform/sms-campaigns.md, docs/memory/platform/campaign-hold-late.md
