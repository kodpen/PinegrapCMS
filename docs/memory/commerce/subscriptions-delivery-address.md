---
name: subscriptions-delivery-address
description: Which address a subscription's renewals go to: the entry chosen from the customer's address book, else the first order's recipient; the receipt goes to the account's current e-mail (#18856)
---

## Which address does a renewal go to?
- The entry of the customer's address book in `subscriptions.address_book_id`, while the entry is the account's own; with no choice, a deleted entry or another person's the first order's recipient, as before (`workflow/decisions-made-product-316.md`).
- The billing address stays the first order's.

Related: docs/memory/commerce/subscriptions-renewal.md
