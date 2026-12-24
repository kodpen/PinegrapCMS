---
name: campaign-profile-switch-writer
description: The code that switches e-mail campaign profiles to their flows (MA9e2): update step marks due, general job converts, the file in data/, the window on events, the report notice and bell, a second run
module: campaign_profile_switch
---

## Where is it?
- `includes/fn/campaign_profile_switch.php`; tests `tests/campaign_profile_switch_test.php`. The decisions it carries out: [[campaign-profile-flow-switch]].

## Who converts, and when? (architect, 2026-11-14, channel 25 message 3005)
- Step 11.0.206 `upgrade_2026_11_0_campaign_profile_flows()` only marks it due (`pg_profile_flow_switch_mark()`): the upgrade request loads no Workspace code. Written once: not with the file there, a flow carrying a profile, or no profile; data/ not writable: an `install_note`.
- The file `data/campaign_profile_flows_<md5(database@host)>.php` (not data/temp, which the clean-up sweeps) opens with `<?php exit; ?>` and holds JSON: status due/running/done, `ceiling` (highest profile id at the update), switched, failed, report.
- Security Scan knows the file by name and content (`pg_security_php_generated_kind()`, #13025): it must never be quarantined, as moving it drops the due mark and the profiles are never converted.
- `job.php` calls `pg_profile_flow_switch_tick()` every tick while the file is there: chain by chain within 20 s (the first always, `pg_profile_flow_switch_goes_on()`, #13762), a Site Log line and a file write each. With none left: status done, the report stored as the plan (`pg_profile_flow_switch_final()`), and one bell line `profile_flows` for role 0, opening the Automatic sends tab (#16313).
- The bell line of the end keeps the count in `title`; the words follow it, also for a line already stored: none became a flow (the report says why), one, several (#19156).
- One tick at a time: lock `job_profile_flows` (`pg_cron_claim()`), the state read again under it; two overlapping ticks had switched a chain twice (bug hunt 125).
- What is done lives in the rows: a flow's start box with `profile_id`, the head turned off. A lost file converts nothing more. A profile above the ceiling stays ("It was made after the update.").

## How is a chain switched?
- `pg_profile_flow_switch_chain()`: `ws_flow_save()` and `ws_flow_publish()` as the owner, then `UPDATE … SET enabled = 0 WHERE id = ? AND enabled = 1`; no row changed: the flow is paused. A refused publish deletes the new draft, so the chain stays a profile with the reason.
- A switched head still on (a tick cut before the update) is turned off by the next tick (`pg_profile_flow_heads_left_on()`, #13762).
- `pg_profile_flow_switched()` reads every published flow's draft, deleted ones too: a chain is never switched twice. Per profile the lowest flow id: a start box pasted into another flow copies `profile_id` (#13359). A draft never published is no switch (#16313).
- A Send an e-mail box to the record's person is checked at publish with a stand-in address (`ws_step_check_stand_in()`); before, every such flow was refused.

## How does an event meet the switch?
- The anchor's rule keeps `profile_id` and `switched_at` only when both are set (`ws_flow_anchor_normalize('event')`, `ws_scheduled_event_switch()`).
- `ws_events_start()` asks `pg_profile_flow_event_starts()`: the event's `ws_events_in.created_at`; inside ±60 s whether the profile mailed the event's person from that second less 60 s, by address or contact (`pg_profile_flow_event_person_sql()`): a profile writes to the contact's address, not always the billing one; by address alone such an order caught at the switch got both mails (bug hunt 125). Pure rule: `pg_profile_flow_switch_starts()`.

## Where is the report?
- `pg_profile_flow_switch_notice()` (`id="profile-flows"`) on E-mail Campaign Profiles and on the Automatic sends tab: under way while due or running; done: "Profiles turned into flows on <date>" opening to the flows made and the profiles left (architect, 2026-11-14). Readers and reasons: [[campaign-profile-screens-left]].

## When do the followers go off?
- `pg_profile_flow_followers_drain()`, `job.php` every tenth minute while flows run: once its head is off and no profile above it has a ready or paused campaign (#16313).
