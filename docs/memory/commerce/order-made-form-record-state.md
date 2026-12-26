---
name: order-made-form-record-state
description: How a form record an order line made says that its order is cancelled or its ticket given back, and which lists of attendees leave such a record out
---

## Is the record of a cancelled or returned ticket still an attendee?
- No: a record an order line made (`forms.made_by_order_item_id`) says how that line stands, read from the order, nothing written on the record. A list that counts or names attendees leaves it out unless somebody asks for it.

Related: docs/memory/commerce/order-made-form-record-link.md, docs/memory/commerce/event-tickets-returns.md
