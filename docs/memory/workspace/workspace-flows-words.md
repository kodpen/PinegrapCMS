---
name: workspace-flows-words
description: Flows words (FF4): an e-mail box's line leads with its subject, Run names tasks only with a task box, a start card drops a line repeating its title
---

## What does an e-mail box's short line say?
- `metaOf()` in `assets/js/workspace_flow.js` through `mailSubjectLine(subject, recipient)`: the subject on one line, a value (`{{…}}`) or a recipient's word (`^^word^^`) in it as "…", then " · " and whom it writes to (`mailRecipientMeta()`: typed addresses, the record's person, a contact group).
- No subject: the recipient alone, as before. The line heads an untitled box on the canvas card and in the List view, where `outlineTitle()` gives the heading alone under the kind (a leading " · " left from the one-line head was dropped).
- Before (until FF4) the line was the recipient alone: two untitled e-mail boxes to the same address read the same.

## When does Run's question speak of tasks?
- `startRun()`: `opensTasks(flow.graph)`, the live graph, true when it holds a `task`, `task_open` or `approval` box. Then `fl_run_ask` ("…its first tasks open at once…") and the customer's help `fl_run_customer_help` ("Its tasks carry the customer's name…").
- Otherwise `fl_run_ask_plain` ("Version N starts at once in the name of the owner of the flow.") and `fl_run_customer_help_plain` ("The run is about the customer…").
- A flow started at a time keeps `fl_run_now_ask`. The channel's run card and `/flow` (`workspace.js`, `startFlowHere()`) still ask `fl_run_ask`: their flow rows carry no graph.

## When does a start card drop its second line?
- `ws_flow_quick_start()` in `includes/workspace/flow_quick.php` gives `name` '' when `ws_flow_quick_line_repeats($title, $line)` says the line repeats the card's title (the event's "when" sentence).
- Repeats: every word of 3 letters or more in the line opens like a title word (its first 4 letters, or the whole word), Turkish letters folded. "A new order is placed" under "When a new order is placed" goes; "A volunteer takes a shift" under "When a volunteer signs up for a shift" stays.
- The dialog then shows no second line (with a search, the area's name). The flow's default name is the title (`label`), so nothing else reads `name`.

## Where is it tested?
- `tests/workspace_flows_canvas_test.php` (Node: the e-mail line, `opensTasks()` and the question's keys), `tests/workspace_flow_quick_words_test.php` (the repeat check and the start card).
