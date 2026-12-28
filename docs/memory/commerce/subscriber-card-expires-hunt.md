---
name: subscriber-card-expires-hunt
description: Bug hunt of a subscriber whose card expires (2026-12-23, #18846): charged on the day named, a new iyzico card beside the old one, the renewal line's schedule, a paused row's date
module: subscription_renewal
---

## What was followed?
- A monthly product and a yearly membership of one customer on a moved clock with a stand-in payment driver: a refused renewal, its retries, the card changed from My Account, the late month taken, a pause of two months, a new address, a raised price, a renewal without stock, a cancel in a paid month, the membership's renewal.

## On which day is a renewal charged?
- On the day the screens and mails name, at whatever hour the daily job runs (`pg_subscription_renewal_day_end()`). Before, the hour of the first order counted: bought at 15:00 with the job at 03:00, "Next charge: 10 February" was charged on the 11th, and a yearly membership closed at midnight until that run.
- A retry is due on its day too, also when the job starts a few seconds earlier than on the day of the failure.
- The next date is counted from the end of the day paid on, so one day is never charged twice.

## Which card does iyzico charge after a change?
- iyzico's page lets the customer add a card and leave the old one. Before, the old token was found in the wallet and charged at every retry until the subscription ended.
- Now `card_update_opened` after the last `renewed` event (`$io['card_page_opened']`; both My Account and `subscription_card.php` write it) lets `pg_payment_iyzico_changed_token()` take the one other card, those of the customer's other running subscriptions (`cards_elsewhere`) aside. Two others: none is guessed, the stored card is charged.
- The replaced card is deleted at iyzico once the new one paid, unless another subscription is charged to it (`subscriptions-iyzico-replaced-card.md`).

## What does a renewal order's line carry?
- The first line's payment period and number of payments (`pg_subscription_renewal_schedule_columns()`). Before, the receipt named no period ("Coffee box, , 1 x") and logged PHP warnings.
- Its start date is never empty nor after the renewal: an empty one is read as the product's start days after the order, so as a line the order did not charge.

## What does a paused subscription name?
- "Next charge if resumed" while its time is ahead, nothing once it has passed, the same day included, as a resume then moves the row a period on (PR #22469); cancelled after that day, no "Runs until", and the cancel form says that it ends (`pg_subscription_operator_next_charge()`: screens, API, webhook, mail).

## What read clean?
- One charge per period, the 1/3/7 days and their mails, the held rows, the price notice 14 days ahead and its first charge, the resume date, stock and the oversold bell, the automatic ERP invoice of each renewal, a cancel in a paid month.

## What was left?
- Issues: renewals keep the first order's address and e-mail (#18856); a cancelled first order leaves its subscription running (#18857).
- "Card ending" shows the old digits until the new card has paid: no message comes from the service's page.

Related: docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/subscriptions-account.md, docs/memory/commerce/subscriptions-iyzico.md, docs/memory/commerce/subscriptions-hunt.md
