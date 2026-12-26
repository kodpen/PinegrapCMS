---
name: campaign-profile-flow-hunt
description: Bug hunt of the converter of e-mail campaign profiles into flows and its dry run (campaign_profile_flow.php, 2026-12-19): what was fixed, what read clean, what was left
module: campaign_profile_flow
---

## What did the hunt read?
- `includes/fn/campaign_profile_flow.php`, `tests/campaign_profile_flow_test.php`, the profile's own scheduling in `create_auto_email_campaigns()` (`includes/fn/mail.php`), the Wait box (`ws_flow_delay_*()`), the e-mail box's settings and checks, the publish check the switch writer meets.

## What was fixed? (#16989)
- A profile counted from its action but set "before" with a send time (old rows; the form and import force "after") makes no campaign: its moment is always past. The converter made a flow that waited for the send time and mailed every action. `pg_profile_flow_wait()` now refuses it: "Its send time falls before its action, so it sends nothing today."
- The e-mail box keeps a subject of 250 characters and a text of 20,000 (`ws_step_config_normalize()`); a profile's subject (255) or plain text (longtext) over them was cut silently. The chain now stays: "Its subject or text is longer than a flow's e-mail box keeps." (`pg_profile_flow_email_cut()`).
- The dry run never asked what the publish refuses: a plain text profile with no subject or text, or a From, Reply-to or BCC that is no address, showed "becomes a flow" and failed at the switch. The converter now runs `ws_flow_problems()` on each graph and keeps the chain with the flow's own sentence.

## What read clean?
- The send time against the Wait box: the profile's "same day if later, else the next day" is the box's first moment at or after (`ws_flow_delay_at_time()`), both in the site's zone; 00:00:00 is no time; length 0 with no time has no box.
- Calendar waits: until `{{trigger.start_at}}` (the reserved repeat's start, ISO UTC) less the length, a passed moment ends the run as the profile makes no campaign; after the start with a time of day matches.
- Followers: each hung once, after its leader's `mail_<id>` on done, with `sent` ≥ 1; rings and followers of a gone profile are orphans; an off follower in a chain that is on keeps it; box ids and order follow profile ids.
- The e-mail box's purpose, page or text, From, Reply-to and BCC (100 characters, as the columns); the profiles have no language column.
- The dry run and the writer share `pg_profile_flow_dry_run()`, so they count alike; ws_flow start outputs are all scalars the box fills.

## What was left?
- A wait in days is 1,440 minutes a day in the Wait box, while the profile adds calendar days: across a summer-time change a wait with no send time ends an hour off. Small; the Wait box's own rule. A time after a date counts calendar days, as the profile does ([[workspace/workspace-flows-delay-after]]).
- A profile counted from a calendar event's start on another action (old rows) or a follower: the profile reads a wrong event; its flow's Wait fails each run on a missing `start_at`. Neither sends; not seen in a real row.
- The owner's reason in a flow's report line is written in the language of whoever ran the conversion, not the reader's.
