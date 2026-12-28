---
name: site-keeper-duties
description: The Site keeper's duties as flows: how the stored permission makes them, which wake is the start box, the channel they report to, why nobody else lists, opens, saves, copies or runs one
---

## How does a duty become a flow?
- The stored permission is the one source: `ws_site_keeper_duties_sync()` (`site_keeper_duties.php`) makes a flow for a new duty, publishes a new version of a changed one and bins that of a removed one. It runs after every change of the record; whoever stores a permission calls it.
- The permission's text stays word for word as it was allowed, so no flow's id is written into it. The duty's key is in the flow: its assistant box has the id `d_<key>` (a key is 30 characters or fewer), and the journal and the job's log keep that id. Of two flows of one key the newest live one stays.
- What the box may do comes from `ws_keeper_duty_box()` alone, never from the entry: an area left out would take the box's default.
- A duty whose flow would write an assistant's answer where people outside the team may read it is refused before it is saved (`workspace-flows-unread-answers.md`).
- A duty that cannot be brought into line is paused, not left as it was: it may hold more than is allowed now. The answer names why.
- A duty paused for three failed runs stays paused until an administrator lets it go on (`site-keeper-allowance.md`).
- Paused: the flows and their start boxes are paused. Ended: they are binned.

## When does it start?
- A flow has one start box: the first wake at a time, else the first event. The others have rows of their own (`site-keeper-wakes.md`); `waiting` counts those that could not be made.
- The rhythm counts from the day the flow was made; that day alone never makes a new version. A day of the month counts from the last month that had it, so 31 stays 31.

## Where does it report?
- Architect (2026-12-27): one channel for the whole keeper, chosen at the set-up, `report.channel_id` of its record. Without it no duty has a flow.
- `ws_site_keeper_channel_refusal($viewer, $channel_id)` (`site_keeper_channel.php`) says why one cannot be it: gone, archived, open to a guest, or not one the choosing administrator reads and writes in. A team's public channel may be; `ws_site_keeper_channel_note()` says every member sees the cards.
- Asked again at every run, with no person: a channel lost since stops the start, pauses the duties and tells every administrator why. They go on at the next change of the record, once the channel is good again.
- The keeper writes in that channel and reads none, that one included: what a member writes there is no duty and no order. The box's working notes are off, as the channel's members may change them.
- The assistant itself must be allowed in the channel, as for every box.

## Who reaches a duty's flow?
- `ws_flow_access()` answers nothing for it to anybody but the keeper, whatever their role: the lists, the canvas, the API, copies, shares and runs ask there. A new reader of `ws_flows` that does not is named with its reason in `tests/site_keeper_flows_test.php`, or that test fails.
- Nobody but the keeper opens a run of a duty either (`ws_flow_run_access()`): the step that brings the keeper's screen (SK14) says who reads its runs, and what a card tells the others of a failed run and its summary.
- Its start box is a hidden row of `ws_scheduled_actions`, which no list shows and no lookup by id finds. Webhooks of flows carry its id and no name, as it has no channel.

Related: docs/memory/workspace/site-keeper-actor.md, docs/memory/workspace/workspace-flows-assist-overview.md
