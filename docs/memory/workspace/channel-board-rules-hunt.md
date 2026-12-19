---
name: channel-board-rules-hunt
description: Bug hunt of a channel board's rules (Automations, includes/workspace/channel_board_rules.php): what was fixed, what read clean, what was left open
---

## What was fixed?
- A refused publish left a stray draft: turning on "Ask for approval" with an approver outside the channel saved the flow, then publish refused it; the rule showed as made, asked no answer again and every later switch failed. Now the approvers are checked first and a just-made flow whose publish is refused is deleted again (`ws_board_rule_make()`).
- A double click on a ready rule's switch made two flows: the make runs under a named lock and reads the rules again (`ws_board_rule_lock_name()`).
- A flow deleted between the list and the switch said "Open this flow in Flows to publish it."; now "There is no such rule." (`ws_board_rule_set_way()`).
- `ws_board_rule_flows()` read each flow's shares in its own query; now one query (`ws_flow_share_rows_prime()`).
- Tests: `tests/workspace_channel_board_rules_hunt_test.php`.

## What read clean?
- A flow the person cannot open (`ws_flow_access()` '') is left out: no name, owner or run count. A binned flow is never listed. A flow with two event starts: the first matching start is the rule's.
- A start edited away from its rule's event or status is no longer the ready rule (`ws_board_rule_key_of()`); two flows of one rule: the live one is the rule.
- Answers: an unknown key is refused; an answer for a rule that asks none is ignored; the next task's title is one line of at most 200 characters (the task box's own limit), shown as text; `{{…}}` in it is filled as in any task box.
- CSRF: both actions go through the panel action table's token check. Off for somebody else's flow is refused before the flows' checks; their refusals come back as they are, translated.
- The gate: a thread, a guest or direct conversation, a role-3 member and flows off on the site all hide "Automations".
- Runs: the week's counts are one grouped query; the week starts on Monday at midnight in the site's zone (noon-based, so a clock change keeps the day), as the dashboard's week does.

## What was left open?
- The week always starts on Monday, while My Tasks follows the language's first day (`pg_list_period_week_first_day()`); a product choice, not changed here.
- A flow at home in another channel but narrowed to this one is listed only for its owner (the query reads home or own flows).
- The last runs read at most 20 runs before the access filter: when most are runs the person may not read, fewer than five lines show.
- An archived channel still shows "Automations" (`ws_board_rules_gate()` does not look at the archive state); whether its rules may be set there is a product question.
- The approver precheck refuses a mixed approver list (some in the channel, some not) as a whole, while the flow's approval box itself only drops the approver who is not eligible; the two disagree.
- A rule's flow that is made and binned at once (publish refused) writes a Site Log "deleted" line for a flow the person never saw.
