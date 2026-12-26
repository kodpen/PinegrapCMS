---
name: user-delete-question
description: What the question before a user is deleted or disabled names - subscriptions, store credit, points, records still on the site; for disabling also flows, messages, applications, bookings (#19651)
module: user_left_behind
---

## What does the question before a delete name, and what does it offer?
- Architect (2026-12-24): the running subscription, the credit and the points, and it offers to cancel the subscriptions. Nothing is cancelled by itself: the renewal job goes on charging the stored card, and the customer can no longer cancel in My Account.
- The switch "Also cancel the running subscriptions (2)", off at the start, posts `cancel_subscriptions=1`; `edit_user.php` and `delete_users.php` then call `pg_user_cancel_subscriptions()` before `pg_user_delete()`: `pg_subscription_store_move()`, the Subscriptions screen's own cancel (status, `operator:` line, mail, card forgotten).
- A cancel that could not be written (a charge in progress, the row changed meanwhile) keeps the account: the notice names the person, the others go on. A card the payment service did not forget is a warning only.
- Edit User's Delete: `pg_user_still_has($id)` and `pg_user_still_has_text($has, 'delete')` (`includes/fn/user_left_behind.php`), after what is left behind (`workspace/gone-person-work.md`).
- The users list's Delete Selected: one selected person by amount, several by how many of them have each (`pg_user_delete_selected_question()`). Own account and roles the editor may not delete: left out.
- Architect (2026-12-25): it also counts the person's records the site still shows, with a link to them; nothing is taken down, no switch (`user-delete-shown-records.md`).
- What goes with the account: `account-own-workspace-rows.md`.

## Where do the numbers come from?
- Credit `pg_credit_balance()` (base currency), points `pg_credit_account_points()` (0 while the reward program is off): the readers My Account uses. No second formula.
- A subscription runs while its status is active, past_due or paused; each amount is written with the currency code of its row.

## What happens to them?
- Deleted: the credit is voided (`commerce/user-delete-store-credit.md`), the points go with the row, a subscription goes on being charged unless the switch was on. An erasure of personal data always ends it.
- Disabled: credit and points are kept, a subscription goes on being charged; no switch, as the account can be enabled again.
- The Subscriptions screen marks such a row "Account deleted" and counts the running ones (`pg_subscription_operator_deleted_accounts()`).

## And through the API?
- `DELETE /users/{id}` and its POST twin name `running_subscriptions` (ids) in the dry run and the answer; `shown_records` is the count (null without `forms:read`); `cancel_subscriptions` (default no) cancels them first and needs `customers:write` too; 409 `subscription_move_refused` keeps the account.

## What does the question before disabling name?
- Scheduled campaigns, put on hold at their hour (`email-campaign-scheduler-right.md`); before a delete too.
- `pg_user_disable_question()`: running flows, scheduled messages and applications (Site API) stop until it is enabled again; bookings, customer visits and open tasks stay; other people's flows that name the person; then what the person still has. Nothing to tell: Save asks nothing.
- Counts are links: `user-held-records.md`.
- `edit_user.php` puts it on the Save button (`data-confirm-content`) only while "Account enabled" is switched off.

## How does the list know before it asks?
- `view_users.php` answers a post of `ask_delete` (token, selection) with the sentences as JSON. Delete Selected waits for it at most five seconds, then the usual question opens (the page's own `pgConfirm()` when there is a switch), without the sentence if no answer came.

## What is not covered?
- The save's notice after disabling, and the recipients in both: `user-disabled-notice.md`. The bookings of a leave entered on the Workspace calendar: #18994.

## Tests?
- `tests/user_left_behind_test.php`, `api_users_test.php`.
