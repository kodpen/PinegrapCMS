---
name: bug-hunt-areas-store-credit-staff
description: The bug hunt of staff store credit on Edit User (2026-12-06): the gift card screen's Last day, a last day past 2106; what was read clean, what was left
module: store_credit_staff
---

## Which area was hunted?
- `includes/fn/store_credit_staff.php`: the Store Credit card on Edit User (balance, the bound cards and their state, Issue Credit with a reason and an optional last day, Void with a reason), who may do it (`pg_credit_staff_allowed()`), and the Store Credit card it draws on Edit Gift Card. The earlier hunt of gift cards and store credit: `bug-hunt-areas-gift-cards-store-credit.md`.

## What did the hunt fix?
- Edit Gift Card's Store Credit card read only `expires_at` for Last day: a card given an Expiration Date on that screen still read "Never" there while Edit User named the date. It now uses `pg_credit_staff_last_day()`, the earlier of the two ends; `edit_gift_card.php` hands `expiration_date` over.
- A last day whose end `gift_cards.expires_at` (INT UNSIGNED) cannot hold, such as a year typed 2206 for 2026, failed with "The store credit could not be written." on a strict database or was clipped to 2106-02-07. `pg_credit_last_day_expires()` now refuses it as a date error; the API's POST /customers/{id}/credit shares the reader.

## What was read clean?
- Rights: role below 3 or `manage_ecommerce`, the same as `validate_ecommerce_access()`; the post checks the token and the card's owner against the account opened.
- Amount in minor units with `round()`, capped at 1,000,000.00; void over the balance read (compare-and-set); the Voided state from the notes in every panel language; the expiry pass closes only by `expires_at`, so a card at 0 past only its Expiration Date reads Used, which is right.
- Money and reasons escaped; log lines in the panel language (`lang()`, a panel screen).

## What was left?
- A card past its Expiration Date with money left (the expiry pass reads only `expires_at`) shows no Void button; it pays nothing and staff can change its date on Edit Gift Card, so no fault.
- An amount far beyond the cap typed with 20 digits wraps in `(int) round()`; the box takes 14 characters and the cap refuses the usual results, so left.
