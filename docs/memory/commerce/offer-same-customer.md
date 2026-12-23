---
name: offer-same-customer
description: Which earlier orders count as this customer's for an offer: the "at most N time(s) per customer" limit and the "new customer" condition, for a member and for a guest (#18651, #18652, #18696)
module: ecommerce
---

## Which earlier orders are this customer's?
- Both conditions of Edit Offer ask the same question: "at most N time(s) per customer" (`pg_offer_usage_counts()`) and "new customer" (`pg_offer_customer_conditions_met()`). Only finished orders count (`complete`, `exported`).
- Member: the orders of the account, the counter sales made to the account's contact (`user.user_contact`), and the guest orders given with the account's e-mail address.
- A counter sale (`orders.type = 'local'`) holds the operator in `user_id` and the buyer in `contact_id`: it counts for the buyer, never for the operator. Before, a cashier lost their own "new customer" offer with the first sale they rang up.
- For a guest, only guest orders given with the same address count. The address is the cart's billing e-mail address.
- A member who signs out and buys as a guest is left as it is.

## What happens before an address is written?
- The offer shows. It is asked again once the cart has the address, and at submit (`pg_order_offer_use_check()`, [[offer-use-at-submit]]).
- An offer that drops because of one of these conditions is taken off without a sentence about the reason.
- The guest view for feeds and the price history (`pg_offer_guest_view()`) has no address, so every customer there is new ([[product-price-history-offers]]).

## How are the addresses compared, and what does it cost?
- `pg_offer_customer_orders_sql()` (pure) builds the one condition both read; `pg_offer_current_customer_orders_sql()` gives it the signed-in account with its contact, or the cart. An answer is kept in the request per offer and condition, so an address written between two checks is seen.
- Folded as `pg_referral_fold_email()` folds: letter case, +tag, Gmail dots, googlemail.com. The database does it, so no column holds a folded address.
- LIKE prefixes before the exact comparison let the `billing_email_address` index be read: on 200,000 orders 9 rows were read, by `EXPLAIN` a range for a guest and an index merge with `user_id` for a member (MariaDB 10.11). `orders.contact_id` has no index: a member with a contact reads the counter sales by `idx_type`. Do not wrap the column of those LIKEs in a function: the whole table would be read.
- Not found: a stored Gmail address with two dots in a row in its first four characters, which is no valid address.
- Test: `tests/offer_same_customer_test.php`.

Related: docs/memory/commerce/offer-use-at-submit.md, docs/memory/commerce/offer-group-condition.md
