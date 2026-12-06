---
name: bug-hunt-areas-store-credit-account
description: The bug hunt of store credit on My Account (2026-12-06): a voided card's state, what was read clean, what was left
module: store_credit_account
---

## Which area was hunted?
- `includes/fn/store_credit_account.php`: the customer's balance, their cards (source, reason, amount, balance, last day, state, the orders that spent them), the reward points conversion form, as the built-in my account templates (`get_my_account.php`) and the designer my_account widget's `store_credit` section read them. Earlier hunts: `bug-hunt-areas-store-credit-staff.md`, `bug-hunt-areas-gift-cards-store-credit.md`; the mails are `bug-hunt-areas-store-credit-mails.md`.

## What did the hunt fix?
- A voided card on My Account: `pg_credit_staff_card_state()` answers `voided` (from the void line in the notes), but `pg_credit_account_view()` labels only open, used and expired, so the Status cell and the widget's badge were empty with an "Undefined array key" warning. The external API's GET /customers/{id}/credit gave `status: voided`, outside its documented open, used, expired ("used means spent or voided"), and the designer list's `__credit_state` did too.
- `pg_credit_account_cards()` now gives `used` for a voided card; the staff screen keeps Voided with its reason. Test: `tests/store_credit_account_test.php`.

## What was read clean?
- Money in minor units (`(int) round()` on the uses, ints on the cards), written once through `pg_format_money()` and decoded before `h()`; the last day as the earlier of `expires_at` and a staff `expiration_date`; the uses only from the customer's own complete, exported or cancelled orders (a cancelled order's card part is not given back by itself, `commerce/order-cancel-gift-cards.md`), Givex rows left out.
- A customer with none: no section, no flag. The conversion form only with a points value set and the minimum reached; `convert_reward_points.php` checks the token and the session's customer, the guarded UPDATE stops a double post, the return path goes through `pg_safe_redirect_path()`.

## What was left?
- A card spent to 0 that later passes `expires_at` reads Expired, not Used: `pg_credit_staff_card_state()` reads a card past its end as expired whatever is left, documented in `commerce/store-credit-mails.md`.
