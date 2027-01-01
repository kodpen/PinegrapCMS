---
name: subscription-change-closes-folder
description: The folder of the product a subscription was changed from closes at the first renewal charged with the new product; what counts as left, closed once, the sentence before the change
module: subscription_folder_access_change, subscription_folder_access, subscription_skip_ends
---

## When does the old product's folder close?
- At the first renewal charged for the new product, a higher or a lower package alike. Until that charge the paid period runs and it stays open. Before, it stayed open for good (#24027).
- Not when the new product gives the same folder without days, nor when something else the customer bought does. A new product that gives the same folder by days leaves those days.
- Access sold by days ends on its own day. The store-wide private folder and edit rights stay.

## Who closes it?
- The `event` of `pg_subscription_renewal_io()`: the `renewed` event is the last write of every road a charge is paid on (the run, a payment confirmed later, one the staff records). It calls `pg_subscription_folder_access_changed()`, which closes through `pg_order_folder_access_profile_ended()`, as the end of a subscription does. A new writer of `renewed` uses the same `event`.
- After a skipped delivery the folder has ended with the skip, and the charge closes nothing (`subscription-skipped-month-closes.md`).
- A failed charge closes nothing. Nor does a payment whose order could not be written: the new folder was not given either; the next charge closes it.

## Which product was left?
- Read from the orders the subscription was charged with, never from the `changed` events: a line is left once a later renewal was charged with another product (`pg_subscription_folder_access_left()`). Two changes before one charge, or a change taken back, need no case of their own; a change of quantity leaves nothing.
- A left line counts for nothing (`pg_subscription_folder_access_ended_lines()`): in what the buyer still holds, and when its order is restored after a cancel. A refund of the new product's order does not open the old folder again.

## Why is it closed only once?
- Only the charge that left a product closes its folder; later ones never look again, so a folder the shop opens by hand stays open. A folder another purchase still gave at that charge closes with that purchase.
- Before #24083 every later charge looked again unless the history had `folder_closed`: a folder kept by a second subscription, closed with it and opened again by hand closed at the next charge. A change charged before the rule existed is not caught up with (no released version had it). No job, no column.
- The event `folder_closed` (staff history "Folder access of the earlier product ended", with the folder's name) is for the history alone. My Account does not show it as the last event.

## What does the question before the change say?
- "The access that comes with <product> ends with the next payment." (`pg_subscription_change_ends_text()`): My Account, `edit_subscription.php`, the assistant's card, the Details of a bulk run. Not when nothing closes: also a right on a folder above, a folder that is not private, a staff account.
- "Skip or change for a product" says it once for all, read from the two products alone, with "unless something else the customer bought gives it" (`pg_subscription_change_ends_all_text()`).
- For one paused past its charge day the day asked is the one a resume would bring (#24083), so days bought beside it that end before that charge do not hide the sentence.
- It is worked out as the charge will do it (`pg_subscription_folder_access_closing()`); who changes the closing changes both.

Tests: `tests/subscription_changed_access_test.php`.

Related: docs/memory/commerce/subscription-folder-access.md, docs/memory/commerce/subscriptions-change.md, docs/memory/commerce/subscriptions-skip-ends-access.md
