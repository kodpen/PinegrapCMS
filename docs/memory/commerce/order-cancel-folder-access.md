---
name: order-cancel-folder-access
description: Private folder access an order granted, taken back on cancel and on a refunded return, given again on restore (#7204); no order reference on aclfolder, so it goes by user and folder
module: order_completion
---

## What happens to the folder access an order granted when it is cancelled?
- `process_order_cancellation()` calls `pg_order_folder_access_cancelled($order)` once, after the reward points. Each active line whose product has `grant_private_access` gives back its quantity less the units its refunded returns took back already (`pg_order_folder_access_lines()`, `pg_order_folder_access_held()`).
- `pg_order_folder_access_revoked()` (pure) decides the `aclfolder` row for the purchase alone: limited access (`private_days` > 0) loses `private_days × units` calendar days from its end, and the row goes when that end is before today; unlimited access (`private_days` = 0) deletes the row. Kept: no row, edit rights (2), rights 0, an access that never ends after a limited purchase (the purchase did not write it, `pg_order_folder_access_extends()`).
- `pg_order_folder_access_left()` (pure) then leaves what the purchases that stay still give. `pg_order_folder_access_bought_lines()` reads the user's other live lines on the folder, `pg_order_folder_access_bought_until()` (pure) adds their days in the order of the sales. A never-ending one keeps the row; a limited one still ahead sets the least end; the end never moves on.
- Purchases that stay but are over leave the row closed, with their last day (PR #23983): deleted, the order's page said "Download now".
- A never-ending row on the store-wide private folder (`ECOMMERCE_PRIVATE_FOLDER_ID`) stays: every order gives it.
- The row carries no order (no schema, owner decision #7204), so a grant staff gave by hand on the same user and folder goes with it; staff give it again by hand. A guest order (user 0) and a product with no folder (send-to page only) have nothing to take back.
- The store-wide private folder every order grants (`pg_order_complete_private_access()`, `ECOMMERCE_PRIVATE_FOLDER_ID`) is not taken back: it is not bought by a line, and another order may hold it.

## And on a refunded return, or a refund by lines?
- A return's refund and View Order's refund by lines call `pg_order_refund_rights_back()` (`order-refund-by-lines-gives-back.md`): the refunded units of each line are taken back, the same rule. What the order keeps on that folder counts beside the other orders, so a never-ending row stays while another never-ending line of the order holds it (#7556), and ends with a limited line that is kept. Skipped for a cancelled order (the cancel took it) and a guest order.

## What does restoring the order do?
- `pg_order_restore_cancelled()` calls `pg_order_folder_access_restored()`: each line with units still held goes through `pg_order_complete_line_folder_access()` again (send-to page left out): a limited access runs on from today or its current end. What ended with its subscription or recurring profile before the cancel is not given again, nor what an order cancelled before the update sold: `order-cancelled-before-update.md`.

## What does an ended recurring profile do?
- `recurring_payment_job.php` calls `pg_order_folder_access_profile_ended()`: the row gets rights 0, unless the user's other lines still give the folder; then it ends with them. A line whose own profile ended and took its access back counts for nothing. Other lines of the same order count (#22676): before, one child's ended fee closed the class folder for the sibling on the same order.

## And a subscription the store charges itself?
- The same function, called when it ends: `subscription-folder-access.md`.

Related: docs/memory/commerce/order-cancel-gift-cards.md, docs/memory/commerce/product-bundles.md, docs/memory/workflow/decisions-made-product-34.md

## A bundle that already holds a private access component?
- It sells until its next save, which is refused; the bundle card names the component with a warning (`pg_pb_render_bundle_card()`).
