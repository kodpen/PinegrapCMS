---
name: bug-hunt-areas-cart-recovery
description: Bug hunt of cart recovery (2026-12-06, #13876): touches, figures, What weakens recovery; counter carts, a message per profile, the operator's mail fixed; what read clean and was left
module: cart_recovery
---

## Which area was it?
- `includes/fn/cart_recovery.php`, `cart_recovery_figures.php`, `cart_recovery_weak.php` and their tests. PR #13876. The counting side's earlier hunt (`bug-hunt-cart-recovery-figures.md`) was not repeated.

## What was fixed?
- A counter sale left open at the till (`orders.type = 'local'`) counted as a shopper's left cart with no address, in Left carts and in the unreachable rule. Both queries share pure `pg_cart_recovery_open_untouched_sql()`, which leaves type local out (`test_cart_recovery_open_untouched_leaves_out_counter_carts`).
- The abandoned-order mail makes one `email_campaigns` row per cart, so the message table listed every mail as its own message with one send and the "sent often, clicked little" rule never reached 20 sends for e-mail. A campaign from a profile now counts as `profile:<id>`, named by the profile (`pg_cart_recovery_message_source()`, `test_cart_recovery_figures_groups_a_profiles_campaigns`). `GET /reports/cart-recovery` gives `source_type` `profile` for it; its description says so.
- A till cart carries the operator's own contact, so a counter sale left open for 6 hours mailed the operator the abandoned-order mail. `pg_abandoned_order_lines_sql()` leaves type local out (the pass and the send-time cancel), and the WhatsApp touch's cart lookup never takes a till cart (`test_abandoned_order_lines_sql_leaves_counter_carts_out`).

## What was read and found clean?
- The touch writer and its duplicate guard, the 6-hour and 7-day edges, the fresh-cart drop, the no-touch row, the restore and key-use marks, the pop-up decision.
- Form payment and renewal orders: written with no `order_date`, so neither left nor untouched.
- The five rules' shares, minimums and the step order; the facts' chunked query; a deleted order on both sides.

## What was left, and why?
- `pg_cart_recovery_restored()` marks the order's last touch of any channel, a page pop-up included, although a pop-up carries no link: only reachable when the pop-up was taken between the mail and a click on another device; not changed.
- A cart whose only touches came after its completion counts as reached and untouched alike: no writer touches a completed order today.
