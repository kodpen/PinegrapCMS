---
name: user-delete-question
description: What the question before a user is deleted or disabled names - running subscriptions, store credit, reward points, and for disabling also flows, scheduled messages, applications and bookings (#19651)
module: user_left_behind
---

## What does the question before a delete name, and what does it offer?
- Architect (2026-12-24): the running subscription, the credit and the points, and it offers to cancel the subscriptions. Nothing is cancelled by itself: `pg_user_delete()` leaves them, the renewal job goes on charging the stored card, and the customer can no longer cancel them in My Account.
- The switch "Also cancel the running subscriptions (2)", off at the start, posts `cancel_subscriptions=1`; `edit_user.php` and `delete_users.php` then call `pg_user_cancel_subscriptions()` before `pg_user_delete()`: `pg_subscription_store_move()`, the Subscriptions screen's own cancel (status, `operator:` line, mail, card forgotten).
- A cancel that could not be written (a charge in progress, the row changed meanwhile) keeps the account: the notice names the person, the others go on. A card the payment service did not forget keeps none, as nothing is charged any more; the staff member reads it as a warning.
- Edit User's Delete: `pg_user_still_has($id)` and `pg_user_still_has_text($has, 'delete')` (`includes/fn/user_left_behind.php`), after what is left behind (`workspace/gone-person-work.md`).
- The users list's Delete Selected: one selected person by amount, several by how many of them have each (`pg_user_delete_selected_question()`). One's own account and a role the editor may not delete are left out.
- Architect (2026-12-25): it also says how many of the person's records the site still shows, with a link to them in Submitted Forms; nothing is taken down by itself, no switch.

## Where do the numbers come from?
- Credit `pg_credit_balance()` (base currency), points `pg_credit_account_points()` (0 while the reward program is off): the readers My Account uses. No second formula.
- A subscription runs while its status is active, past_due or paused; each amount is written with the currency code of its row.

## What happens to them?
- Deleted: the credit is voided (`commerce/user-delete-store-credit.md`), the points go with the row, a subscription goes on being charged unless the switch was on. An erasure of personal data always ends it.
- Disabled: credit and points are kept, a subscription goes on being charged; no switch, as the account can be enabled again.
- The Subscriptions screen marks a row "Account deleted" when its `user` row is missing and counts the running ones above the list (`pg_subscription_operator_deleted_accounts()`).

## And through the API?
- `DELETE /users/{id}` and its POST twin name `running_subscriptions` (ids) in the dry run and the answer; `cancel_subscriptions` (default no) cancels them first and needs `customers:write` too; 409 `subscription_move_refused` keeps the account.

## What does the question before disabling name?
- `pg_user_disable_question()`: running flows, scheduled messages and actions, and the person's applications (Site API) stop while the account is off and go on when it is enabled again; bookings ahead stay as they are; then what the person still has. Nothing to tell: Save asks nothing.
- `edit_user.php` puts it on the Save button (`data-confirm-content`) only while "Account enabled" is switched off.

## How does the list know before it asks?
- `view_users.php` answers a post of `ask_delete` (token, selection) with the sentences as JSON. The click on Delete Selected waits for it, at most five seconds, then the usual question opens (the page's own `pgConfirm()` when there is a switch, as the list's bulk click takes none); without an answer it opens without the sentence.

## What is not covered?
- The save's notice after disabling, and the recipients in both: `user-disabled-notice.md`. The bookings of a leave entered on the Workspace calendar: #18994.

## Tests?
- `tests/user_left_behind_test.php`, `tests/api_users_test.php`.
