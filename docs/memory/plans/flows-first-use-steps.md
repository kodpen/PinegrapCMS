---
name: flows-first-use-steps
description: Steps FF1 to FF4 of flows-first-use: box names by kind in the trial, notices, card and log; the editor's List view, run card, badge and bar; Quick setup's dry check; words
---

## FF1: where is a box still named by its id?
- `ws_flow_box_name($node)` (`includes/workspace/flows.php`, about line 857) gives the label, else the id.
- Callers that reach people: `flow_trial.php` (a step's `name`, about 477), `flow_runs.php` (the activity log's box name, about 4085; a task's title when the box has none, about 3157), `flow_run_chain_notice.php`, `flow_run_events.php`, `flow_failure_reason.php`, `includes/dashboard/v2/cards/flows.php`, `api_flows.php` (a step's name), `flow_loops.php`, `flow_split.php`, `flow_draft.php`.
- Each takes the name from `ws_flow_box_names($nodes)` of the graph it holds, one call per graph. Where only the node is at hand, a new `ws_flow_box_kind_name($node, $kinds = null)` gives the title, else the kind's label. `ws_flow_box_name()` stays for what compares or stores ids (the uniqueness check about `flow_runs.php` 1402).
- Stored run steps are not rewritten. Tests: `tests/workspace_flow_problem_names_test.php` grows; a trial of a graph with untitled boxes names none `start` or `step1`. No screen is drawn; the PR says so.

## FF2: what changes in the editor and the list?
- `assets/js/workspace_flow.js`, `assets/css/backend.src.css` (the `.wsf-` rules).
- List view: `outlineTitle()` (about 13128) and the head built after it show, for a box with no title, the card's short line `metaOf(node)` where the title would be, as `fillBox()` (about 3822) does. A task box with no title keeps "Untitled".
- A run or a trial in the List view from 768 px: the rows end before the side card while `.wsf-side` is open, so no row lies under it.
- A canvas box's state badge (Tried, Done, Failed, Next) does not cut the kind's label: when both do not fit the badge takes its own line of the card.
- The bar of a published flow keeps Publish and ⋯ on its first row down to 768 px; the view switch gives way first (icons only, `.pg-seg-icons`).
- The Try's mark for a box whose try would do nothing (an e-mail box with nobody to write to; read what `ws_flow_trial_walk()` gives it: `status`, `said`, `refusal`) is drawn in the warning tone with its note, not as Done.
- The flows list: `.wsf-flow-table` has no top margin, wide and phone.
- `node --check`, the canvas's Node tests; opened on a sandbox at 1440, 800 and 375 px, light and dark.

## FF3: how does the Summary know what is missing?
- `includes/workspace/flow_quick.php`: `ws_flow_quick_check($viewer, $data)` builds the graph as `ws_flow_quick_setup()` does (`ws_flow_quick_graph()`) and returns its `ws_flow_problems()`, each with its box id; nothing is saved. Panel action `ws_flow_quick_check` beside `ws_flow_quick_setup` (`includes/workspace/actions.php`, `includes/panel/actions.php`, `direct.php`).
- `assets/js/workspace_flow_quick.js`, `drawSummary()`: asks once per change of the choices. Under a step's line its problem's text in the warning tone; the step's pencil opens its setting. With any problem the lead says the flow is saved as a draft until the marked steps are filled, and the main button reads "Save as a draft" whatever the switch says. A late or refused answer changes nothing drawn.
- Tests: PHP for the check's answer (a notify step with nobody), Node for the Summary's marks. Opened on a sandbox, wide and 375 px.

## FF4: which words change?
- `workspace_flow.js`: an e-mail box's short line (`metaOf()`) is its subject when it has one, the recipient after it. The Run box's sentence names tasks only when the flow has a task, task_open or approval box.
- `flow_quick.php`: a start card's second line is left out when it says what its title says.

## What does every step keep?
- New texts through `lang()` and `php tools/tr_add.php`. A step that draws fills the PR's "Screen check" and fixes what it meets on its screen.
