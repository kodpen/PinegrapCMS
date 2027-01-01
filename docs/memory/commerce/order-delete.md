---
name: order-delete
description: What deleting an order removes (delete_order.php, the only delete of a placed order), the stock it puts back and the question before it, the legal document copies, who calls it
module: order_delete_stock, order_delete_places, order_bulk
---

## Who deletes an order?
- Only `delete_order($request)` (`delete_order.php`) deletes a placed order; an unfinished cart is also dropped by Reorder and Create Order. The external API, MCP and the Workspace have no delete, and erasing a person's data anonymises orders. Callers: the order screen's Delete (`view_order.php`), the orders list bulk delete (`edit_orders.php`), the panel action `pg_panel_delete_order()` (`includes/panel/commerce.php`) and the customer's own unfinished order (`order_history_delete_order.php`).
- It writes the audit row and a site log line.

## What happens to its stock? (#19571)
- Architect (2026-12-24): the deletion asks as the cancel box does. `pg_order_delete_stock_back()` (`includes/fn/order_delete_stock.php`) puts back the units the order holds that have not left the shop, per unit (`units-to-send.md`), before the rows go, under the cancel's lock. A line nobody can tell of counts as left. Before, the stock stayed short without a word.
- Only `complete` and `exported` orders hold stock: a cart took none, and a cancel settled a cancelled order's.
- View Order's Delete question has the switch "Put the stock back": on with the units still here; off when all left, and then it offers all (goods that came back). The list's Delete Selected asks the server first (`delete_question`, `data-confirm-ask`) and names both figures in units; its switch gives the units still here or nothing.
- `$request['order']['put_stock_back']` is true, false or left out (the default); the panel's own action `delete_order` passes it on.
- The stock history gets the order number and the note "The order was deleted."; units back at a closed location are told (`stock-put-back-note.md`).
- Where does the cancel differ (`order-cancel-stock.md`)? Who cancels a counter sale expects the goods back at the counter; who deletes an old sale does not.

## And its event places? (#24275)
- They are free again, as after a cancel: first for the date's orders sold without one, then on sale, and the waiting list is told (`includes/fn/order_delete_places.php`). Only a `complete` or `exported` order, and only with Tickets on. Before, its tickets went and its places stayed taken for ever.

## What goes with it?
- `order_items`, `ship_tos`, `order_item_gift_cards`, `applied_gift_cards`, the order's `form_data` rows (never `order_id = 0`), `shipping_tracking_numbers`, its return requests and their lines (`pg_returns_delete_for_order()`), the kept legal document copies in `order_documents` when the table exists, and its pick wave and pack rows (`pick_wave_orders`, `order_packs`; `pick-pack-tables.md`).
- A ready or paused "order abandoned" or review request (product-review-request-email.md) e-mail campaign of the order is set to cancelled, not deleted. The session's active order is dropped when it is the one deleted.

## Why are the legal document copies deleted?
- They hold the buyer's name, address, phone, e-mail, IP and browser. Before PR #1088 they stayed after the order was gone: personal data nothing could reach. And MySQL 5.7 does not keep AUTO_INCREMENT across a restart, so a new order could get the deleted one's id; `pg_legal_documents_store()` then found copies "already stored" and the new customer's receipt and document page showed the old customer's documents.
- Test: `test_legal_documents_deleted_with_the_order` (`tests/legal_documents_test.php`).

## What stays behind in the ERP?
- `erp_invoices.order_id` and `erp_waybills.order_id` keep the deleted order's id (clearing them is not decided). The ERP screens read `o.id AS order_exists` from their `LEFT JOIN orders` and draw the order with `erp_order_link_html()` (`includes/erp/waybills.php`): linked while the order is there, plain "#N (silinmiş)" after, so no link opens view_order.php's 404. Test: `tests/erp_order_link_test.php`.
