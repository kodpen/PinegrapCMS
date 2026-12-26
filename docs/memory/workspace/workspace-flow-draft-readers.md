---
name: workspace-flow-draft-readers
description: Who reads a flow draft's name, boxes and reason: who asked, as far as they reach the flow it is about at each read; a flow not made yet stays with who asked; else kind and number
---

## Which flow is a draft about?
- `ws_flow_draft_about()` (`includes/workspace/flow_draft.php`, pure): the flow it was opened as (`flow_id` of its snapshot), else the one it changes (`base`), else 0: a flow not made yet. The row's `record_id` is 0 in every case.

## Who reads what it holds?
- `ws_flow_draft_sees()`, the rule of `workspace-change-asker.md` for this kind: only who asked. A flow not made yet needs nothing more, a dismissed draft of one included.
- Of a flow there is, who asked reads as far as `ws_flow_for()` lets them at that moment, whatever their role. While the draft waits: `edit`, what opening it asks. Closed (opened or dismissed): `view`, for the flow's name and the card's picture.
- `read_card` gives the boxes, so it asks `edit` always (`ws_change_values_read()`).
- A flow in the Recycle Bin or gone is reached by nobody.

## What does the card say otherwise?
- Kind and number, by `ws_change_kind_said()`: "Flow #4 to be changed", "Flow #4 was changed", "Flow #4 was added". `hidden` is true; no boxes, reason, picture, link or opening. It can still be dismissed.
- The API's answer is the card's; `read_card` gives "draft flow #4" and its state. The told block of a talk names no value of a flow draft to anybody.
- Everybody else reads that a flow draft waits, for whom, and what became of it.

## And a card of the older kind `scheduled`?
- Not covered: it never changes a flow that exists; it keeps its own rule (`workspace-scheduled-draft-proposals.md`).

## How is it tested?
- `tests/workspace_flow_draft_readers_test.php`: card, API and `read_card`, by role, right and state.

Related: workspace-flow-draft-proposals.md, workspace-change-asker.md, workspace-flow-card-embed-server.md
