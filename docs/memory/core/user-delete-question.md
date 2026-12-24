---
name: user-delete-question
description: What the question before a user is deleted or disabled names - running subscriptions, store credit, reward points, and for disabling also flows, scheduled messages, applications and bookings (#19651)
module: user_left_behind
---

## What does the question before a delete name?
- Architect (2026-12-24): what the person still has: a running subscription, credit, points. It only tells and stops nothing.
- Edit User's Delete: `pg_user_still_has($id)` and `pg_user_still_has_text($has, 'delete')` (`includes/fn/user_left_behind.php`), after what is left behind (`workspace/gone-person-work.md`).
- The users list's Delete Selected: one selected person by amount, several by how many of them have each (`pg_user_delete_selected_question()`). One's own account and a role the editor may not delete are not counted, as the deletion skips them.

## Where do the numbers come from?
- Credit `pg_credit_balance()` (base currency), points `pg_credit_account_points()` (0 while the reward program is off): the readers My Account uses. No second formula.
- A subscription runs while its status is active, past_due or paused; each amount is written with the currency code of its row.

## What happens to them?
- Deleted: the credit is voided (`commerce/user-delete-store-credit.md`), the points go with the row, a subscription goes on being charged until it is cancelled on the Subscriptions screen; the question says so. Only an erasure of personal data ends it.
- Disabled: credit and points are kept, a subscription goes on being charged.

## What does the question before disabling name?
- `pg_user_disable_question()`: running flows, scheduled messages and actions, and the person's applications (Site API) stop while the account is off and go on when it is enabled again; bookings ahead stay as they are; then what the person still has. Nothing to tell: Save asks nothing.
- `edit_user.php` puts it on the Save button (`data-confirm-content`) only while "Account enabled" is switched off.

## How does the list know before it asks?
- `view_users.php` answers a post of `ask_delete` (token, selection) with the sentence as JSON. The click on Delete Selected waits for it, at most five seconds, then the usual question opens; without an answer it opens without the sentence. The post never goes to `delete_users.php`, so a lost field cannot delete.

## What is not covered?
- The e-mail settings that still name the address, on Edit User: #19032. The bookings of a leave entered on the Workspace calendar: #18994.

## Tests?
- `tests/user_left_behind_test.php`.
