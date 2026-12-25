---
name: booking-deposit-order-names-day
description: A booking deposit's order names the service, day, hour and person it holds: receipt, View Order, order page, Order View widget, API, the booking widget's last screen (#19477)
module: booking_deposits, order_receipt_notes, widgets_order_told
---

## Which booking does a deposit's order belong to?
- Under the deposit's line the order receipt (e-mail and page, HTML and plain text) and View Order name the service, the day, the hours with the site's time zone, the staff member and the status (PR #19779). Before, only the booking linked to the order, and the receipt named the deposit's product alone.
- `pg_booking_deposit_of_order($order_id)` alone reads it, from the booking as it stands now. The line is the order's first one (`pg_booking_deposit_order_write()` writes one line). A booking whose row is gone draws nothing.
- Receipts: `pg_order_receipt_notes()['booking']`, drawn with the membership line by `pg_order_receipt_line_html()` / `pg_order_receipt_line_text()`. A page's own layout file prints it through `$item['member_line']`; one without that gets it above the order (`pg_order_receipt_layout_messages()`).
- View Order: `pg_booking_deposit_order_lines($id, $user)`, in the line's grey line, so Print has it too. The link to Edit Booking is there for who may open the booking (`pg_booking_agenda_user_scope()`: roles 0-2 every one, a user-role staff member their own).

## What does it say when the booking changed?
- Moved: View Order and the receipt page show its present time; the mail keeps what held when it was sent.
- Cancelled: "Cancelled". Held while it is being paid: no status on the receipt, "On hold" on View Order. The mail of a deposit paid on arrival is drawn while the row is still held, so it names no status.
- A hold that ran out: "Hold ran out" on View Order, "Cancelled" on the receipt.
- Paid after its time was taken: the receipt names no day and says that the time is no longer held; View Order says "Requested" and "Deposit awaiting refund".

- A bundle's contents stand in the same place (`pg_order_receipt_notes()['contents']`, [[product-bundle-parts-told]]).

## Is the staff member named only when the customer chose one?
- No: the booking does not keep whether the customer picked a person or "Anyone available". The person it was given to is named, as every booking mail does, by the contact's name, never the login name.

## And where the customer or an application reads the order (PR #19872)?
- The order page in My Account (`get_view_order_screen_content.php`): the receipt's words under the line, no link and no staff note. The generated layout prints `$item['member_line']`; a page's own layout file without it gets the words above the order. Membership lines are not drawn there.
- The Order View widget, so a designed receipt page and its e-mail too: item token `__item_booking` (plain text, in the item loop and the `order.items` list), else in the block above the order. `__item_member_line` does not carry it.
- `GET /orders/{id}` (REST and MCP): `booking`, null for any other order: `id`, `order_item_id`, `service_name`, `staff_name`, `start_at`, `end_at`, `state` (a booking status, or `lapsed`, `lost`). Not in the list of orders nor in the answer of a change. `orders:read` is enough, as for the order itself.
- An order without a deposit costs no query more: the order's own query asks for the booking's id (`pg_booking_deposit_order_column()`, over `bookings.idx_order_id`) and `pg_booking_deposit_of_order()` returns at 0. The widget had read it already with the receipt's notes.
- Only the buyer reaches the page and the widget; both refuse anybody else before the booking is read.

## What does the booking widget's last screen say?
- The day and the hour after the closing words, as without a deposit: `pg_booking_pay_done_time()`, null when the time is not held.

Tests: `tests/booking_deposit_order_test.php`, `tests/booking_deposit_pay_test.php`

Related: docs/memory/commerce/booking-deposits.md, docs/memory/commerce/order-receipt-membership-and-renewal.md, docs/memory/commerce/booking-deposit-late-payment.md
