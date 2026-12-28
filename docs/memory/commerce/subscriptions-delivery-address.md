---
name: subscriptions-delivery-address
description: Where a subscription's renewals go: the entry chosen from the customer's address book, else the first order's recipient; the tax, method and note that follow; mails to the account's e-mail
module: subscription_address
---

## Which address does a renewal go to?
- `pg_subscription_address($id)` is the one answer for the renewal, My Account, the panel and the API: `source` (`chosen`, `first_order`, `none`), `entry_id`, `fell_back`, `address`.
- `chosen`: the entry of `subscriptions.address_book_id` while `address_book.user` is the subscription's `user_id`; it is read at each renewal, once, before the charge (`delivery` of `pg_subscription_renewal_first_order()`), so a corrected entry gives its corrected text and one edited or removed while the charge runs counts from the next. No choice, a deleted entry or another person's: the first order's recipient (`fell_back` for the last two). `none`: a digital product.
- The billing address stays the first order's (`workflow/decisions-made-product-316.md`).

## How is an address chosen?
- `pg_subscription_address_set($id, $entry_id, $user_id, $detail)`: entry 0 takes the choice back, user null is the shop. `pg_subscription_address_check()` answers the same refusal without writing (a dry run).
- Refused: `not_found`, `closed` (cancelled, ended), `not_sent`, `pickup` (the first order is collected), `entry` (gone or another customer's, one answer), `incomplete`, `not_delivered` (no enabled shipping method carries the product there), `busy`. Taking it back asks only the first two.
- Under the renewal's lock; event `address_changed` or `address_cleared` whose detail says who, never the address (events outlive an erasure).

## What does a new address do to the tax?
- `pg_subscription_price_today()` takes the rate of the address it goes to. Another amount is told by the price notice, at once after the choice; the daily run tells it when an entry was corrected or deleted.
- Until the notice's date the customer pays the old amount, and the tax inside it is the new place's (`pg_subscription_address_line_elsewhere()`): a parcel to France is not written with Germany's rate. A rate that changed in the same place waits for the date as before.
- One in another currency than the base follows the new place's rate the same way, on its own net price (`subscriptions-own-currency-tax.md`).

## What else follows the address?
- Shipping method: the first order's while it serves the address's zones and, when a street address became a PO box or the other way round, is ticked for that kind (`po_box`, `street_address`); else the only offered one that does; with several, or none any more, the order has none and the packer chooses. A renewal charges no shipping, wherever it goes, and is written and sent also when the shop stopped shipping there: it is paid already.
- The shipping form's answers (a note for the courier) and the district are taken over only for the same place; the product form's always. In Turkey the district is the city box.
- Phone: the entry's; an entry has no e-mail.

## Which e-mail address?
- `pg_subscription_account_email()`: the account's current one, on the renewal order (receipt, invoice, later mails) and before the contact's for the subscription's own mails (`email_address_first`).
- Account gone or without an address: as before, the first order's on the order, the contact's and then the first order's for the mails.

## Erasure, export, merging?
- An erasure deletes the address book, ends the subscription and clears the column; the export lists it. A deleted account's entries go with it, so a subscription left running falls back. Merging contacts touches neither: both hang on the account, and accounts are never merged.

Tests: `tests/subscription_address_test.php`.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-renewal-tax-rate.md, docs/memory/commerce/subscriptions-price-notice.md
