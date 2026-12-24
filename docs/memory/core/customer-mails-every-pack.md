---
name: customer-mails-every-pack
description: Why a customer's e-mail had an English subject on a German, Spanish or French site: the wording was only in the Turkish pack; which mails' texts every shipped pack must hold, and the test
module: order_paid_mail
---

## Why was a payment e-mail English for a German buyer?
- The mail was built in the order's language (`pg_order_mail_lang()`), but its texts stood in the Turkish pack alone: `lang()` prints the English of a key a pack lacks.
