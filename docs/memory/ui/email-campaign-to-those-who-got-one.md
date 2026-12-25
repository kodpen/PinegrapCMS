---
name: email-campaign-to-those-who-got-one
description: New Campaign's "People who got a campaign" and Edit Campaign's "Send a correction": who counts, who is left out, how the source campaign is kept and read at the send
module: email_campaign_got
---

## How is a correction sent to exactly the people who got a campaign?
- New Campaign, Recipients card: "People who got a campaign" is a picker beside the contact groups. "Send a correction" on Edit Campaign opens New Campaign with it filled in (`?got_campaign_id=`). No new permission.
- Architect (2026-12-24): choice A of #19130. A campaign with a wrong offer code stopped at "3 of 6" had no way to write to those three; a contact group reaches all six again.

## Which campaigns can be chosen?
- Manual ones that reached somebody and are complete, paused or cancelled; newest first, searched by subject. One still scheduled or being sent is not listed: it reaches more people meanwhile.
- An automatic campaign is one message to one person, so it is not listed. A flow's group mail is an ordinary manual campaign and is.
- The User role sees only the campaigns it made, as on Edit Campaign.

## Who counts as having got it, and who is left out?
- `email_recipients` rows with `complete = 1` and not `failed`. Edit Campaign's "3 of 6" counts a failed row as done, so the number here can be lower.
- What a manual campaign asks holds: opted out, left the campaign's lists, bounced or complained, refused at İYS, deleted, or in no group the person may use. A transactional campaign skips the opt-in, as with groups. One line says how many of the N get it and why the rest do not.
- A typed address of the first campaign is kept as a typed one. A group, the choice and a typed address naming one person give one mail; an excluded group removes from the choice too.
- The rows are fixed when the campaign is made, as with groups; the send asks the opt-outs again.

## Where is the source campaign kept?
- `email_campaigns.action = 'campaign_received'`, `action_item_id` = its id, `type` stays manual. No profile can be given that action (a test holds it). Architect (2026-12-24): no new column.
- The send reads the contact groups of the source too, a correction of a correction back to the first (`pg_email_campaign_got_list_ids()`, twenty steps at most): a correction has no groups of its own, so somebody who left the list after it was saved would still get it.
- Edit Campaign names the source with a link, "A campaign you may not open", or "A campaign that was deleted since". A deleted source took its groups along: then only the global opt-in, bounces and İYS are asked.
- `view_email_campaign.php` is the web version recipients open: it never names the source.

## What is not there yet?
- `POST /campaigns` and the assistants cannot choose it. `GET /campaigns` shows the action and its id; the API text still says only automatic campaigns have one.

## How long does a big one take?
- 20,000 recipients: saved in under a second, about 70 queries more than for three. `pg_email_campaign_insert()` writes 500 rows a statement; one by one it took 4.4 s.

Tests: `tests/email_campaign_got_test.php`.
