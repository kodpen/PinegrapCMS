---
name: email-campaign-scheduler-right
description: A scheduled campaign is sent with the right of the person who scheduled it; without that right it is held (paused with a reason) until a person with the right sends it or schedules it again
module: email_campaign_right
---

## Whose right does a scheduled campaign ask when it is sent?
- A scheduled campaign is sent with the right of the person who scheduled it, as New Campaign asks it (architect, 2026-12-25): `pg_email_campaign_sender_refusal()`.
- Asked: the account, the campaign right (`pg_user_email_access()`, which `validate_email_access()` asks too), for a role 3 user their own campaigns only, the included and excluded groups (`validate_contact_group_access()`), the page's folder, the campaign whose people it goes to. A group or page deleted since asks nothing.

## Who scheduled it?
- Whoever saved it last: `last_modified_user_id`, else `created_user_id`. Every save of a ready campaign puts its text and time on the schedule again: Edit Campaign, `PATCH /campaigns/{id}`, `POST /campaigns/{id}/schedule`, a change in the Workspace, Send now.
- Through the API it is the application's owner, for a flow's e-mail to a group the flow's owner. No person (both 0) and an automatic campaign: not asked.
- A new writer of `email_campaigns` that is not a person's act leaves `last_modified_user_id` alone.

## Where is it asked?
- Once, at the send: the job at each run, before the late check and the pick (`pg_email_campaigns_hold_without_right()`), for the due ones; the Send Campaign window at each batch, there for whoever pressed it.
- One sent in part is held the same way: the rest waits, those who got it stay as sent.
- A right that cannot be read (a failed query) holds nothing: that run of the job sends nothing and the next one asks again.

## How is it held?
- `status = 'paused'` (the column is an ENUM) and the reason in `config_text`, `campaign_held_<id>`: `deleted`, `disabled` or `no_right`. A campaign paused by hand has no reason row.
- One bell and one Site Log line, by the run that changed the status (`pg_campaign_held_tell()`, `platform/campaign-hold-late.md`); the bell row's `order_total` ends in the reason.
- It never goes by itself when the right comes back. Released, scheduled again or cancelled, the bell and the reason go (`pg_email_campaign_held_clear()`; the job prunes those of deleted ones, `pg_campaign_held_reasons_prune()`).

## What is shown?
- Campaigns list: "On hold" with the reason under it, not "Paused". Edit Campaign: the reason with "Send now" and "Cancel"; a reader who may not send it gets no "Send now" and a posted one is refused. A save that schedules one its person may not send warns at once (`pg_campaign_save_refused_text()`).
- API: `held_reason` on Campaign, null for one paused by hand. Pinegrap AI reads it too.

## What about SMS campaigns?
- The same rule, with its own table and reason name: `platform/sms-campaign-scheduler-right.md`.

Tests: `tests/email_campaign_right_test.php`.

Related: docs/memory/platform/campaign-hold-late.md, docs/memory/core/email-campaign-pick-at-send.md, docs/memory/core/email-campaign-send-claims.md
