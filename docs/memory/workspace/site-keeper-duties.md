---
name: site-keeper-duties
description: The Site keeper's duties as flows: how the stored permission makes them, which wake is the start box, the channel they report to, why nobody else lists, opens, saves, copies or runs one
---

## How does a duty become a flow?
- The stored permission is the one source: `ws_site_keeper_duties_sync()` (`site_keeper_duties.php`) makes a flow for a new duty, publishes a new version of a changed one and bins that of a removed one. It runs after every change of the record; whoever stores a permission calls it.
- The permission's text stays word for word as it was allowed, so no flow's id is written into it. The duty's key is in the flow: its assistant box has the id `d_<key>` (a key is 30 characters or fewer), and the journal and the job's log keep that id. Of two flows of one key the newest live one stays.
- What the box may do comes from `ws_keeper_duty_box()` alone, never from the entry: an area left out would take the box's default.
- A duty that cannot be brought into line is paused, not left as it was: it may hold more than is allowed now. The answer names why.
- Paused: the flows and their start boxes are paused. Ended: they are binned.

## When does it start?
- A flow has one start box: the first wake at a time, else the first event. The others are counted in `waiting` until the wakes have a table of their own.
- The rhythm counts from the day the flow was made; that day alone never makes a new version. A day of the month counts from the last month that had it, so 31 stays 31.

## Where does it report?
- The box needs a channel. One for the whole keeper, `report.channel_id` of its record; without it no duty has a flow.
- The keeper is a member of no channel. `ws_can_read_channel()` and `ws_can_post_channel()` give it that one private channel, and public ones as any manager. The assistant itself must be allowed in the channel, as for every box.

## Who reaches a duty's flow?
- `ws_flow_access()` answers nothing for it to anybody but the keeper, whatever their role: the lists, the canvas, the API, copies, shares and runs ask there. A new reader of `ws_flows` that does not is named with its reason in `tests/site_keeper_flows_test.php`, or that test fails.
- Its start box is a hidden row of `ws_scheduled_actions`, which no list shows and no lookup by id finds. Webhooks of flows carry its id and no name, as it has no channel.

Related: docs/memory/workspace/site-keeper-actor.md, docs/memory/workspace/workspace-flows-assist-overview.md
