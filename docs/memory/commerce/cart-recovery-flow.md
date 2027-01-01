---
name: cart-recovery-flow
description: Recovered carts: the touch an automation flow's reminder of a left cart leaves (source flow): when it is written, what keeps it once a message, the known limit
module: cart_recovery_flow
---

## When does a flow's message leave a touch?
- In a run that "When a cart is left" (`order.abandoned`) started, for a box whose recipient is the person of the record (`recipient = record_person`), the moment the message really went out. A typed address or number is a notice to somebody else: no touch.
- The cart is asked again at the sending (`pg_cart_recovery_left_cart()`): ordered or changed under 6 hours ago while the message waited, no touch.
- Channel: that of the message, `email`, `sms` or `whatsapp`; the e-mail in a WhatsApp message's place is `email`. Source: `flow` + `ws_flows.id`, so the name still shows when the run is swept.

## Where is it written?
- SMS and WhatsApp: the queues' runs, when the outbox row becomes `sent`; the reference `flow:<run>:<pass>:<box>` leads to the run, its order, flow and version (`pg_cart_recovery_flow_queue_sent()`). No column was added.
- E-mail: `ws_scheduled_mail()` carries `on_outcome = cart_reminder`, `outcome_ref = <order>:<flow>`; the mail queue calls `pg_cart_recovery_flow_mail_sent()` when the row is sent. A mail sent at once (no job) calls it there. The box's own "sent" also means "queued" or "kept as refused", so it is not asked.
- A mail with an outcome handler keeps its sender when the site's address changes; `cart_reminder` is excepted in `pg_mail_queue_sender_moved()`.

## What keeps it to one a message?
- Architect: every message sent is one touch, a retry writes none, the run's second reminder has its own. `pg_cart_recovery_touch()` therefore skips its "already there" question for `flow` only.
- Once is kept by the queue's claim and by the unique reference: a second try, a box taken up again and two passes at a time leave one (`tests/cart_recovery_flow_test.php`).
- Known limit: a process that stops between the sending and the writing leaves no touch; nothing writes it later.

## How do the figures count it?
- Two touches of one source on one cart: `sent` 2, reached, came back and recovered 1. The link marks the last message sent, the completion one touch, as with two campaigns.
- A flow has one row a channel. A deleted flow (`status = 'binned'`, or gone) reads "Automation flow #id".
