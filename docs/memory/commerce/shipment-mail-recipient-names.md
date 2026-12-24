---
name: shipment-mail-recipient-names
description: The mail-merge field recipient_names of the "Order Shipped" and "Order Delivered" e-mails: whose parcel an e-mail speaks of, when it is empty, which addresses count, which name is written
module: shipping, install_first_day
---

## Whose parcel does an "Order Shipped" or "Order Delivered" e-mail speak of?
- `^^recipient_names^^` names the recipients of the addresses that e-mail is about, only when the order goes to more than one address. With one address it is there and empty, so `[[...^^recipient_names^^...||...]]` takes its else part.
- Why: a company that sends one order to thirty people got thirty e-mails with one subject, apart only by the tracking number (#19432).
- Owner's choice A of #19432: the field, and a line with it in the text a new installation gets; texts already on a site stay as they are.
