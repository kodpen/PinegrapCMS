---
name: workspace-flow-draft-start-check
description: A drafted flow that starts on an event the site does not have (order.placed) goes back with the nearest events; the path each start check stands on (#22472)
---

## What happens to a draft that starts on an event the site does not have?
- It is not drafted: Pinegrap AI (`propose_flow`), Claude's answer and an application's or agent's proposal get "This site has no event order.placed.", then the nearest events by name. The model sends the right name and the person gets a flow they can publish.
- Before (#22472), the draft was taken with no problems, its card read "When something happens that this site no longer tells", and only Publish refused it: `ws_flow_problems()` asks only whether an event is named, the rest was asked by `ws_flow_publish_check()` alone.

## Which check is it?
- The one Publish makes, `ws_flow_anchor_check()` with the person's rights, called by `ws_flow_draft_start_problems()` (`includes/workspace/flow_draft_start.php`). There is no second list: the names come from `ws_events_catalog()`.
- `ws_flow_problems()` is left as it is: a person saving an unfinished flow on the canvas is told and refused nothing more, and saved flows open and run as before.

## Which path does each start stand on?
- No event at all, no date, no table, no channel of a mention: `ws_flow_anchor_problems()` through `ws_flow_problems()`, as before.
- Unknown event, an event of a part that is switched off, an event whose records the person may not see, a filter value that is none, a date that has passed, a channel or table they may not read: `ws_flow_draft_start_problems()`.
- An event the site keeps but offers no start for as it is set up (the shop is off) gets only events of its own family as nearest: `customer.created` is no stand-in for `order.created`.
- Leave rules: `ws_flow_leave_problems()`, already part of `ws_flow_problems()`. No box waits for an event: Wait waits for a time.

## Who is refused what?
- Pinegrap AI: every start problem, once (`flow_tries`); a second time the draft is kept and the card names it. Claude: every start problem, each time.
- An application or agent proposing over the API: an unknown event alone; its other unfinished settings stay on the card (`workspace-flow-draft-proposals.md`).
- A patch is asked about the start boxes it touches only, and with nobody's rights in a flow of somebody else: its owner publishes it.
- `read_flow` names an unknown event of a saved flow among its problems.

## Where do the nearest names go?
- To the model alone (`ws_flow_draft_event_hint()`); the card says the short sentence. Nothing was added to the standing hints (`assistant-change-kinds-on-demand.md`).

Tests: `tests/workspace_flow_draft_start_test.php`.

Related: docs/memory/workspace/workspace-flow-ai-drafts.md, docs/memory/workspace/workspace-flow-ai-hints.md, docs/memory/workspace/workspace-flows-start-gone.md
