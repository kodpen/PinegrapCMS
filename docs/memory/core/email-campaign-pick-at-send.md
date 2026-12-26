---
name: email-campaign-pick-at-send
description: A campaign to a contact group filled by rules picks that group's people when the send starts, not when the campaign is made; hand-kept groups and typed addresses stay as picked
module: email_campaign_pick
---

## Who does a scheduled campaign to a group filled by rules reach?
- Owner (2026-12-25): who meets the group's rules at the moment of the send. Who left the rule since the campaign was made is dropped, who entered it is added, each under the opt-in and suppression rules of that moment.
- Why: the people were picked when the campaign was made, so a reminder planned a week ahead reached those who had already ordered and missed those who came in since (PR #20285).
- An excluded group filled by rules is read then too: who it selects now goes, whichever group they came from; a hand-kept group's person it kept out before and does not any more gets it, while still in that group.
- Stay as picked: a hand-kept group's people, a typed address (never dropped), the people of an earlier campaign. Somebody a hand-kept excluded group has now is not added.

## How does a row say where it came from?
- By `email_recipients.claim_token`, empty until the first claim, so no column was added: `pick_rule_<n>`, `pick_hand_<n>`, `pick_typed_<n>`, n the number of excluded groups. `pg_email_campaign_insert()` writes them through `pg_email_campaign_pick_later()`, for a campaign stored paused. One written ready (a flow's e-mail to a group) goes as it was picked.
- Whom an excluded rule group kept out of a hand-kept group stands in `config_text` (`campaign_left_out_<campaign>_<n>`, contact ids) until the pick.
- A new writer of recipient rows copies the mark, as `pg_email_move_waiting_mail()` does.

## Why is it picked once?
- `pg_email_campaign_claim_query()` takes only rows with an empty token: nothing is sent before the pick, also when it fails (tried at the next run). The pick clears the marks last, in one transaction under `GET_LOCK`; without marks no run picks again, after a pause or a failed delivery either.
- Doors: the job (`pg_email_campaigns_pick_due()`, only when the campaign's turn comes within the run's number of mails) and Send now (`pg_email_campaign_pick_at_send()`).
- The rules are run fresh, not read from the group's stored members. The campaign's included rule groups and the groups their rules name are recomputed first when older than 15 minutes (architect, 2026-12-25, #20573): the check before each e-mail reads stored members, and dropped who had left one list and just met the other group's rules. While the base currency moves the pick waits.
- 100,000 people: about a second and 30 MB, 500 rows a statement.

## What if a group changed meanwhile?
- Rules changed: the new ones count. Turned into a hand-kept group: those picked who are still in it.
- Deleted: its people are not written to. An excluded group deleted: nobody is added, as whom it kept out is not known.
- Nobody left: the campaign completes, the Site Log and Edit Campaign say so.

## What is said?
- New Campaign (under the group), Edit Campaign, the campaigns list: "The recipients are picked when the campaign is sent", with today's count by the group's members (`pg_email_campaign_pick_estimate()`). API: `recipients.estimate`; the assistant's card says "About N today".

## Do SMS campaigns do the same?
- They keep no rows: the people are read when the campaign is queued, from the group's stored members (at most an hour old).

Tests: `tests/email_campaign_pick_test.php`.

Related: docs/memory/core/email-campaign-scheduler-right.md (asked before the pick), docs/memory/core/email-campaign-send-claims.md, docs/memory/core/audiences-overview.md
