---
name: card-expiration-split
description: How submit_order.php splits the card's single Expiration field into month and year (pg_card_expiration_split()), and the "Undefined array key 1" fault it fixed (#13038)
module: ecommerce
---

## How is the single Expiration field read?
- `submit_order.php` (card payment, single Expiration field) calls `pg_card_expiration_split()` (`includes/fn/ecommerce.php`): split on `/`, each side trimmed, a missing side `''`. A missing field (`null`) gives two `''`.
- An empty month or year is refused with "The expiration is not valid." on the Expiration field; then a 1-digit month gets a leading 0 and a 2-digit year gets `20` in front, and the past / too-far checks run.
- The old two-field layout (`expiration_month`, `expiration_year`) is read as posted, without the split.

## What was the symptom before #13038?
- `trim($expiration_parts[1])` on a value without a slash (for example `Test`) logged "Undefined array key 1" and a `trim(null)` deprecation on PHP 8.0 and later; with display_errors on, then "headers already sent". The order was already refused; that answer is unchanged.
- Test: `tests/card_expiration_test.php`.
