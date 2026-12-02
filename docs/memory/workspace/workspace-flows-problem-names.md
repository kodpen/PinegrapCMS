---
name: workspace-flows-problem-names
description: Flow problems, the trial, run notices, the activity log, the dashboard card and the API's steps name boxes as the canvas; values as Box › Value; no id or {{…}} (PR #4189, FF1)
---

## Which helper names a box in a problem?
- `ws_flow_box_names($nodes, $kinds = null)` (flows.php), id => name, like `nameOf()` in workspace_flow.js: the title (`ws_flow_box_raw_title()`: a task, task_open or approval box's task title, else its label); a value in the title as `[Box › Value]`, a value no box gives makes it untitled.
- Untitled boxes take their kind's name (`ws_flow_kinds()` label); when several share a kind they are numbered in the graph's order: "Post a message (1)", "Post a message (2)". The canvas draws the plain kind name; the number only tells them apart in the list, and each problem carries the box id for selecting it.
- Used by `ws_flow_graph_check()` (and the per-kind `*_problems($config, $name)` it calls), `ws_flow_reference_problems()`, `ws_flow_loop_problems()`, `ws_flow_problems()`, `ws_flow_publish_check()`'s refusals, `ws_flow_member_problems()`, `ws_flow_member_graph_refusal()`.
- `ws_flow_card_graph()` names the boxes of a draft card, the flow window and the scheduled flow window (its section headings) the same way: they showed `start` and `post`.

## Where else does a box go by that name?
- What people read of a run or a trial (FF1 of flows-first-use, PR #12915): the Try panel's step `name` (`flow_trial.php`), a box try's split/delay refusal, the loop try's sentences, a task's title when its own title is empty, the activity log's "tried again"/"skipped" line.
- Also the failure notice (`flow_run_chain_notice.php`), run events and the API's `steps[].name` (`node_id` stays the id), the dashboard flows card (path and "Failed at"), a failure's empty values, the AI draft card's lines and removed boxes.
- `ws_flow_graph_box_name($graph, $node)`: the names worked out once per graph (cached by its boxes), for a run's steps read one by one.
- `ws_flow_box_kind_name($node, $kinds = null)`: where only the box is at hand (a Split box run): the title (`ws_flow_box_raw_title()`), else the kind's label; never the id, values not named, no number.
- A task box goes by its task title over its label, as the canvas draws it.

## Where does the id stay?
- `ws_flow_box_name()` (label, else id) stays only to compare or store: `ws_flow_box_unique_name()` (a task's marker line, its uniqueness check). Stored run steps are not rewritten; `duplicate_id`, `bad_id` and the API's `node_id` show the id.

## How is a read value named?
- `ws_flow_value_label($box, $field, $nodes, $names)`: "Check a web address › Outcome" (field label from `ws_flow_condition_field_label()`, the box from `$names`); `$box` '' is the start box; a field the box does not give keeps its key; a box not in the flow gives "a value of a box that is not in the flow".
- A reference to a missing box reads "The box X reads a value of a box that is not in the flow."; a start value the start does not give: "The box X reads the value k, but <start>, which starts the flow, gives no value k."
- Codes `duplicate_id` and `bad_id` still name the id: they are about the id itself.

## Which test holds it?
- `tests/workspace_flow_problem_names_test.php`: names, numbering, titles with values, value labels, a graph whose problems hold no `value_1`, `end_1` or `{{`, `ws_flow_box_kind_name()`, `ws_flow_graph_box_name()`, the run texts' sources and a trial of untitled boxes naming none `start` or `step1`.
