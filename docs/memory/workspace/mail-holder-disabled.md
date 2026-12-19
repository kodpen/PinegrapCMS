---
name: mail-holder-disabled
description: A Workspace e-mail conversation is not given by hand to a disabled account (mail_status.php): the check, the API field, the two holder selects, what is still open
---

## What is refused?
- `ws_mail_conversation_check()` refuses a disabled account as the new holder: error `assignee_disabled`, "That person's account is disabled.", on the holder field (panel) and `assignee_id` (API `ws_api_mail_conversation_*`). `ws_mail_holder_refusal($person, $disabled, $may_answer)` is the pure part.
- Taking a conversation oneself is unchanged (a disabled account cannot sign in to take it).

## Why was it needed?
- `ws_rights()` reads only the role and `excluded`, so a disabled account still counted as a member and `ws_mail_can_answer()` let it through. The conversation went to a person who could not sign in, and nobody answered the customer. Found by the "I am away" hunt (#16775), which closed the same gap for stand-ins with `ws_is_team_member()`.

## What do the holder selects offer?
- The mail pane (`mail_pane.php`): its `members` go through `ws_mail_holder_choices()` with `ws_disabled_ids()` (people.php, one query; none before `user_disabled_at`).
- A channel's card: `ws_channel_detail()` marks such members `disabled: true`; `holders()` in `workspace_mail.js` skips them. A disabled person who already holds one reads "Somebody else".

## What is still open?
- The incoming mail rule's "Give it to" (`ws_mail_rules_run()`, mail_rules.php) does not ask the account's state; left while #16777 held the file.

## Tests?
- `tests/workspace_mail_status_test.php`: `test_workspace_mail_holder_*`.
