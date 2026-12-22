---
name: workspace-flows-return-arrow-canvas
description: Return arrows on the flow canvas (#15787): made by drawing to a box before, the count row, dashed round its boxes with a ↺ n pill, the List view line, a box's pass in a run
---

## How is a return arrow made?
- Draw an arrow (or "Connect to…") to a box before the box it leaves, `wouldLeadBack()`: `connect()` adds it with `back: 0`, chooses it and puts the focus on its count. Nothing else marks it: an arrow to a box after stays a plain arrow.
- `back: 0` is "no count yet": the store keeps it and the graph check names it (`bad_return`, `workspace-flows-return-arrows.md`), so the count is required without a default.
- `graphOf()` keeps `back` as the store does (digits a number, anything else 0); before #15787 the editor dropped the key on load.

## Where is the count set?
- On the arrow's form (`edgeForm()`): a sentence of what it runs again (`fl_back_text`), then the row "At most [n] times" (`backCountRow()`, `pg-input`, 1 to 50, required, `aria-invalid` while empty). Typing folds into one undo step and redraws the pill; left, the field shows the count kept (99 becomes 50).
- In its box's Next list (`connections()`, the List view's open box too): "then back to {box}, at most {n} times" with the same row.

## How is it drawn?
- Dashed in the arrows' own colour round the boxes it runs again (`flowReturns()`, the JS twin of `ws_flow_returns()`; `backFrame()` their extent), by the canvas core's `around()` (`options.around` of `edge()`, `pg_graph_canvas.js`): left to right under the boxes into the target's left edge; top to bottom beside them on the right into its head. Never routed.
- Its pill "↺ n" (`backPill()`, "↺ ?" with no count), after the outcome's name when the box names its outcomes.
- No "+" on it (`state.edgeMids` has no entry, `insertOnEdge()` refuses it), and the outcome it sits on stays free (`freeOutcome()`), so the "+" after the box still offers the arrow that goes on.

## What ignores it?
- Like the store: `orderedNodes()` (List view order), `arrowMaps()` (values offered), `flowLoops()`, `downstream()`; on the server Tidy up (`ws_flow_auto_layout()`), where the loop it made pushed every box to the last column.

## What does the List view and a run show?
- Each box of the List view writes its return arrows under its heading (`fl_back_line`), but the open box, whose form shows them.
- A run: a returned box shows its pass beside its state, on the canvas and in the List view (`passText()`, `pg-pill wsf-run-pass`): "2 of 5" is its second time of at most five, the first run and the arrow's four returns. The arrow is marked taken once its end ran at a pass after 0.
- On a card the pass pill is 14 px high, the head's line (#16088): at 16 px a head wrapped under the badge pushed the title out of the 72 px card.

## How is it tested?
- `test_workspace_flows_canvas_return_arrows` (Node, the script's own functions), `test_graph_canvas_sizes_ports_and_targets` (`around()` both ways), `test_ws_flow_tidy`.
