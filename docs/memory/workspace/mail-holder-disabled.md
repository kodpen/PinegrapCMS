---
name: mail-holder-disabled
description: A Workspace e-mail conversation is not given by hand to a disabled account (mail_status.php): the check, the API field, the two holder selects, the mail rule
---

## What is refused?
- `ws_mail_conversation_check()` refuses a disabled account as the new holder: error `assignee_disabled`, "That person's account is disabled.", on the holder field (panel) and `assignee_id` (API `ws_api_mail_conversation_*`). `ws_mail_holder_refusal($person, $disabled, $may_answer)` is the pure part.
- Taking a conversation oneself is unchanged (a disabled account cannot sign in to take it).
- Only a new holder is checked: the conversation's current holder sent back (now disabled) is no change, so a status change in the same PATCH goes through (`$current` of `ws_mail_holder_refusal()`, #16854). Before, the API answered 422 and the conversation stayed open. A deleted or no-longer-allowed id still gets `assignee`. A closed conversation opened again loses a gone holder (`conversation-of-gone-holder.md`).

## Why was it needed?
- `ws_rights()` reads only the role and `excluded`, so a disabled account still counted as a member and `ws_mail_can_answer()` let it through. The conversation went to a person who could not sign in, and nobody answered the customer. Found by the "I am away" hunt (#16775), which closed the same gap for stand-ins with `ws_is_team_member()`.

## What do the holder selects offer?
- The mail pane (`mail_pane.php`): its `members` go through `ws_mail_holder_choices()` with `ws_disabled_ids()` (people.php, one query; none before `user_disabled_at`) and `ws_team_ids()`: a member who left the team stayed in the channel and was offered, then refused (PR #17764). A refused change puts the select back.
- A channel's card: `ws_channel_detail()` marks such members `disabled: true`; `holders()` in `workspace_mail.js` skips them. A disabled person who already holds one reads "Somebody else".

## And the incoming mail rule's "Give it to"?
- `ws_mail_rules_run()` (mail_rules.php) asks `ws_team_ids()`, whose `ws_team_condition()` has `user_disabled_at = 0` (#16777): a disabled account is passed over and the conversation stays with nobody. The rule form's people and its save check use the same list.

## Tests?
- `tests/workspace_mail_status_test.php`: `test_workspace_mail_holder_*`, `test_workspace_mail_rule_holder_leaves_disabled_out`.
