---
name: order-made-form-record-link
description: An order line and the form record it made name each other: forms.made_by_order_item_id, who sees the link on View Order, on Edit Submitted Form and in the API, what a deletion and a copy do
---

## How do an order and the form record it made name each other?
- `forms.made_by_order_item_id` keeps the order line that made the record, written when the order completes; the order is read through `order_items`. Older orders get no link and the screens say nothing about them.
