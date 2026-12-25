---
name: campaign-profile-switch-hunt
description: Bug hunt of switching e-mail campaign profiles to flows (campaign_profile_switch.php, job tick, followers, bell, 2026-12-18, #16313): four faults fixed, what read clean, what was left
module: campaign_profile_switch
---

## What did the hunt read?
- `includes/fn/campaign_profile_switch.php`, its callers in `job.php` (tick, followers every tenth minute), `ws_events_start()` / `ws_events_switch_starts()`, `ws_scheduled_event_switch()`, the bell in `includes/notifications.php`, `tests/campaign_profile_switch_test.php`.

## What was fixed? (#16313)
- A tick cut (time limit, fatal, a Throwable the job catches) between `ws_flow_save()` and `ws_flow_publish()` left a never-published draft carrying `profile_id`. It counted as switched, so the next tick turned the head off with no live flow: neither the profile nor a flow mailed again, and the screens hid the chain.
- Now `pg_profile_flow_switched_rows()` skips a flow with `version_id` 0, and the tick deletes such a draft first (`pg_profile_flow_switch_orphans()`: per profile the unpublished flows before its first published one), so the chain is switched again.
- `pg_profile_flow_followers_done()` turned followers off while their head was still on (a switch under way, or a head a cut tick left on): the head's later campaigns got no follow-up. A follower now waits for its head to be off.
- A tick cut after a chain was switched whole but before it wrote the file left the chain out of `switched`: "Flows made so far" and the bell's count were short of the report. The tick adds such chains (head off, flow made) from the plan (`pg_profile_flow_switch_recorded()`).
- The bell line said profiles were turned into flows also when none was (#19156). Its words follow the count kept in `title`, for lines already stored too: none (the report says why), one, several.
- The bell said "The report is on the E-mail Campaign Profiles screen." and linked there; that screen leaves once no profile is left. It now says "The report is on the Automatic sends tab." and opens `messages_automatic.php#profile-flows`, where the report always is.

## What read clean?
- The window rule (`pg_profile_flow_switch_starts()`) and the event's person by address or contact; events outside ±60 s skip the campaign read.
- The lock under `pg_cron_claim()` with the state read again under it; the file written by rename after every chain; the done bell rung only when the done state was written.
- A refused publish deletes its draft; a failed chain stays failed for the conversion and is listed with its reason in the report (`pg_profile_flow_switch_final()`).
- The update step marks once; the report reader by role and the flow links by `ws_flow_for()`.

## What was left?
- A tick cut after the publish leaves the head on until the next tick turns it off (`pg_profile_flow_heads_left_on()`); events from S + 60 s to that moment get the profile's mail and the flow's. S is in the published version, so moving it needs a republish: an architect question, not changed here.
- A disabled head becomes a paused flow by publishing and then pausing; a tick cut between the two leaves the flow live, and no later tick can tell it from a flow resumed by hand.
- S is taken before the save and publish; a publish slower than 60 s would widen the gap above. Not seen in practice.
