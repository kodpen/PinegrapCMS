---
name: bug-hunt-areas-mcp-job-order-shipped
description: The job hunt mcp-job-order-shipped (bug-hunt-areas-14, PR #12557): yesterday's paid orders found and one marked shipped over MCP; the calls in order, the four faults fixed, the gaps
---

## Which job was it?
- `mcp-job-order-shipped` of `bug-hunt-areas-14.md`: find yesterday's paid orders, mark one shipped with its carrier and tracking number, so that the customer's notice goes out as the panel sends it. Held against View Order's "Mark as shipped" (`commerce/order-mark-shipped.md`).

## Which calls does an assistant make, from the tool list alone?
1. `orders_list` with `updated_since` and `date_to` = yesterday's date, `status` = `complete,exported`, `sort` placed_desc; then keep the rows whose `payment.awaiting_payment` is false.
2. `orders_get` with the chosen `id`: `shipments[].id` (the `ship_to_id`), `tracking_numbers` empty (not shipped yet), `method.code`.
3. `orders_ship` with `id`, `ship_to_id` (needed with several addresses), `tracking_numbers` [the number], `carrier` (key or name), `ship_date` today, `notify` true; first with `dry_run` true, which now says `customer_notice`.
- Optional before 3: `store_shipping_methods` for the method's carrier. Calls 1–3 were only read: no sandbox, no live site.

## What was fixed?
- Step 1: the Order said nothing about payment, so "paid" could not be told from an awaited bank transfer: `payment.paid_at`, `payment.awaiting_payment` (`api/api-order-payment-state.md`).
- Step 3: a basket (incomplete) took a shipment and, with notify, mailed its owner: now 409 `order_incomplete` (`api/api-order-shipment-notice.md`).
- Step 3: the answer did not say whether the customer is told, where the panel shows "No shipping e-mail is set up: the customer will not be told.": `customer_notice` on the answer and the dry run.
- Step 3: `notify` did not say that every call carrying it mails again, while the tool invites repeating the call: the description now says it.

## What are the gaps?
- Step 3, the lines: "Mark as shipped" writes every line of the address shipped in full (`pg_shipping_bulk_mark_recipient()`); the API route sends no lines and no route takes a shipped quantity, and `GET /orders/{id}` items carry none. After the job the lines keep shipped quantity 0, so the dashboard pipeline card's pending count (`includes/dashboard/v2/cards/pipeline.php`) and pick waves' shipped units still count them.
- Step 1, not a gap: the list carries no shipments, so "not yet shipped" takes one `orders_get` per order.

Related: docs/memory/workflow/bug-hunt-areas-14.md, docs/memory/api/api-order-shipment-notice.md, docs/memory/api/api-order-payment-state.md
