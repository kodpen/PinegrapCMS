---
name: workspace-flows-change-box-held
description: Change a record on a record that is gone or already holds the values (#21097, #21098): the sentences, on every road: flow box, scheduled action, approval, Try this box
---
## What when the record is gone?
- `ws_scheduled_action_input()`: "The record to change is not there: Contact #3. It may have been deleted." (no name: nothing is left to read one from). "Choose the record to change." only for an empty setting.
- A deleted page or file has no folder to ask for the right, so roles 0 to 2 are asked for the kind alone and then told it is gone. A role-3 member hears "You may not change a record of this kind." for a gone record as for one they do not reach: the sentence never tells which ids exist.

## What when the record already holds the values?
- The step ends well, writes nothing, posts no decision: "“Ann” already held these values: nothing was changed", `record_id` given to the boxes after it. Before, the run failed with "Nothing in it differs …", so a flow started by "Contact changed" that changes the contact ended every time with a failed run.
- `ws_changes_input()` refuses such an update with `same` true; `ws_scheduled_change_held()` makes the sentence. A proposal in a channel is still refused with "Nothing in it differs …". `same` is false when only a remark (a field with no column, no move) was given: that change can never do anything and still fails.
- Several fields: only those that differ are written and named.
- A scheduled action in a channel names the record as its decisions do (`ws_change_decision_named()`).
- A change asked for approval first (role-3 owner): nobody is asked, the box ends done (`held` in `ws_step_change_ask()`'s answer); one that comes to hold the values while the request waits ends done once approved. Try this box says the same sentence.
- A reader without edit reads "A change box ran.": whether anything was written is the editors' to know.

## Tests
- `tests/workspace_flow_change_record_test.php`, over `tests/helpers/change_box_run.php`.
