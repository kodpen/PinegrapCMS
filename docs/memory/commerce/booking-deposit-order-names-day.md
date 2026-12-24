---
name: booking-deposit-order-names-day
description: The line of a booking's deposit names the service, day, hour and staff member it holds: in the receipt e-mail, on the receipt page and on View Order, with a link to the booking for staff (#19477)
module: booking_deposits, order_receipt_notes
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

## What does not carry it?
- The customer's own order page in My Account (`get_view_order_screen_content.php`), pages with the Order View widget (`widgets_lists_order.php`), so a designed receipt page too, and the API's order. The API's booking names its order (`order_id`).
- The booking widget's last screen after a deposit: still open in #19477.

Tests: `tests/booking_deposit_order_test.php`

Related: docs/memory/commerce/booking-deposits.md, docs/memory/commerce/order-receipt-membership-and-renewal.md, docs/memory/commerce/booking-deposit-late-payment.md
