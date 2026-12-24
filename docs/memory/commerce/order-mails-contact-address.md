---
name: order-mails-contact-address
description: Which address each e-mail of an order goes to when the order stores none (a counter sale): the contact's, by pg_order_mail_address(); which mails ask it, which do not, and why
module: order_mail_address, order_paid_mail
---

## Which address does a mail of an order without an e-mail address go to?
- The contact's, by `pg_order_mail_address()`: a counter sale stores no billing address, and its buyer is the contact. A walk-in sale has no contact and gets nothing.

Related: docs/memory/commerce/order-paid-mail.md, docs/memory/commerce/order-returns-after-a-repair.md
