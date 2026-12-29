---
name: subscriptions-change-shop
description: A subscription's goods changed by the shop: edit_subscription.php, the API and the assistant; dearer goods go out at the old amount until the new one was told two weeks ahead
module: subscription_change_shop
---

## Who can change it, and where?
- Staff: "Change product or quantity" on a subscription's row page opens `edit_subscription.php`. "Show the amount" is a GET, "Save" posts what was shown.
- The API: `GET …/subscriptions/{subscription_id}/choices` (products, quantities, form fields; never the answers given, which `GET /subscriptions/{id}` has) and `POST …/change` (`customers:write`, `moves_money`, `dry_run`). `amount`, `date` and `state` (all as the dry run said them) are optional; one that has moved answers 409. `told_before` lists the amounts told earlier that still come.
- The assistant: the move `change` of the kind `subscription` with `product_id`, `quantity` and `amount` as text ("81.16 USD", as a money field would be converted to the shop's currency). Without the amount the refusal says it. A form's missing answers are left to the screen.
- All of them, and My Account, write through `pg_subscription_change_posted()` and `pg_subscription_change_set()`: what is offered and refused is in `subscriptions-change.md`.

## What happens to the amount?
- `pg_subscription_change_effect()`: an equal or lower amount counts from the next charge on. A higher one waits, as the shop cannot agree for the customer: the new goods go out at the next renewal at the old amount, and a `price_notice` 14 days ahead brings the new one (`subscriptions-price-notice.md`).
- An amount already told stands on its own day, a rise and a decrease alike, unless the new amount is lower: 15.00 told, goods at 18.00 chosen, 15.00 is charged on the told day and 18.00 a charge later. A told rise to 25.00 and goods at 30.00: 25.00, then 30.00.
- The `changed` event settles every notice before it, so the told amounts that stand are written again behind it as `price_notice`, then the new amount's, each with `; stands` at the end of the detail. `pg_subscription_price_on()` applies such a one also when it is a rise, and a later price waits for the charge after it.
- What a change says of the next charge holds too: its event ends in `; holds <day>`, and a rise after it, by another change or by the price, waits for the charge behind that day (symptom before: 15.00 told, then two changes, and 30.00 taken on the told day).
- A set number of payments that ends before the notice's day keeps the old amount to the end (`ends`; in the API `amount_stays`).
- Customer, staff and assistant in one cycle, with skips, told rises, an exemption and a set: what was told is what was charged at three renewals. A skip taken back leaves a told day where it is. (confirmed 1, 2026-12-28)
- A told day whose charge was skipped moves to the next charge with the shop's change.

## What if something changed while the page was open?
- `pg_subscription_change_state()` is a mark of the goods, the answers, the amount, what was told, the charge day and what the change does. The panel form, My Account and the API post it back; another one now is refused as a moved amount. An assistant's card keeps the mark of the subscription it was made from (`from_goods`) and is out of date with another.

## Which mail goes out?
- One: `subscription_updated` (`subscriptions-change-mail.md`), with the waiting amount in the price fields; its sentence goes to the end of a text that does not name it. When no profile of that action is on, the `subscription_price_changed` mail is sent for the notice. The screen says when neither goes.

## What is not there?
- No typed price, no other period (`plans/subscription-skip-change.md`), and no webhook of its own.

Tests: `tests/subscription_change_test.php`, `tests/workspace_change_subscription_test.php`, `tests/api_customers_test.php`.

Related: docs/memory/commerce/subscriptions-change.md, docs/memory/commerce/subscriptions-operator-screen.md, docs/memory/commerce/subscriptions-change-mail.md
