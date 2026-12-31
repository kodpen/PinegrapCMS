---
name: order-mails-contact-address
description: Which address each e-mail of an order goes to when the order stores none (a counter sale) or the customer has another since; the mails that ask it, those that do not; a counter sale paid later
module: order_mail_address, order_paid_mail
---

## Which address does an e-mail of an order go to?
- `pg_order_mail_address()`: the contact's of today, else the order's (`order-returns-after-a-repair.md`). Many at once: `pg_order_mail_addresses()`.
- A counter sale stores no billing address: its buyer is the contact staff picked, also when that contact got an account later. A walk-in sale, a contact without an address and an erased contact get nothing.

## Which mails ask it?
- Payment received, partial refund, "Your order stands", cancellation, store credit of a cancellation, every return mail, "Notify the people who reserved" and the date that is back, the e-mail surveys after a delivery and a ticket, "Your pre-order is out" (sent on the day the files open, months after the order; from #22890).
- View Order's cancel box and refund dialog and the API's `customer_notice` name the same address.

## Which do not, and why?
- A checkout's receipt, tickets, reward and line e-mails: the address was typed a moment ago; without a billing page a signed-in buyer's order takes the contact's, and a guest's goes to the store alone (`order-without-billing-page-hunt.md`). A subscription's renewal writes its order with an address of its own (`includes/fn/subscription_renewal.php`). A gift card goes to the recipient on its form.
- Campaigns about an order (completed, shipped, delivered, review request, subscription): `create_auto_email_campaigns()` takes the contact's address itself and asks its consent.
- The tickets of a counter sale are made without a mail (`event-tickets-model.md`); a flow's e-mail to the person of an order reads the order's own address, so running flows do not start to write to till customers.

## How does the buyer of a counter sale hear that a later payment arrived?
- The receipt that closes the sale's own ERP invoice asks for the mail (`erp_invoice_refresh_paid()`). `orders.payment_method` is empty on a counter sale, so `pg_order_mark_paid()` never runs for it (#20001). One paid at the till has its `paid_at` and gets no such mail (`erp/erp-counter-paid-at.md`).
- Money taken while the sale is completed sends none: nobody waited for it (`pg_order_paid_mail_at_till()`, held only inside `pg_local_order_complete()`).
- Once a sale: a receipt undone and recorded again sends nothing. The undo keeps a `config_text` row `order_payment_undone_<order id>`; an online order is told again (`order-paid-mail.md`).
- Nor does money recorded more than a day ago and allocated now, or an invoice closed by a return (`pg_order_paid_mail_counter_told()`).
- With the ERP off nothing records a later payment, so there is no mail.

## What does the Site Log say?
- One line when a payment, refund or restore mail went to the contact's address and not to one stored on the order; it does not write the address, since the log outlives an erasure.

Tests: `tests/order_mails_contact_address_test.php`, `tests/order_mail_address_test.php`.

Related: docs/memory/commerce/order-paid-mail.md, docs/memory/commerce/order-returns-after-a-repair.md, docs/memory/commerce/counter-sale-overview.md
