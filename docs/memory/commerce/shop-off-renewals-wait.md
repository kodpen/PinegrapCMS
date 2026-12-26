---
name: shop-off-renewals-wait
description: Commerce switched off: renewals wait (a passed date moves on, nothing missed is charged), the counter sale closes without the ERP, a marketplace gets no stock and its orders are named to staff
module: shop_switch, subscription_renewal, subscription_renewal_shop_off
---

## What happens to subscriptions while Commerce is off?
- Nothing is charged. `pg_subscription_renewals_run()` asks the database's switch first (`pg_subscription_renewal_shop_on()`) and goes to `pg_subscription_renewals_shop_off_run()` (`includes/fn/subscription_renewal_shop_off.php`, loaded only then).
- A date that comes moves to the next date of its own series, under the renewal lock; history "Not charged: Commerce was switched off" (event `renewal_shop_off`), one Site Log line a run, no mail, no webhook.
- A retry of a refused payment (days 1, 3, 7) is not made up for: the row stays past due and its next date has all its retries.
- Paused, cancelled and ended rows are left alone. No VAT id is checked and no price change is told; both come with the first run after.

## What happens when it is switched on again?
- Nothing special: every passed date has moved already, so no code runs at the switch and no column keeps when it went off. A yearly plan whose day passed is charged a year later.
- A day counts as missed when a nightly run met it with the shop off. Off and on between two runs loses nothing and charges nothing twice.
- Did the job not run at all meanwhile, one period is charged, never more (`pg_subscription_renewal_next_at()`).

## What of a charge made before it went off?
- It is settled as on any day: a paid report is booked, a held charge is asked about, one without an outcome ends after 7 days, and staff may settle it. A run cut short after sending asks the service first; with no such charge none is sent.
- Switched off while the job runs: the switch is asked before each row, the payment under way is booked, the rest keep their date.

## Which charges can the shop not hold back?
- PayPal Payments Pro profiles: PayPal charges them. The line beside the switch counts them.

## What else closes?
- The counter sale (Create Order, Add Local Order on the ERP dashboard) with the ERP off too; with the ERP on it stays open (`shop-off-what-is-owed.md`). The product search always stays, for the Bundle card. `POST /orders` refuses either way.
- Marketplaces: `mp_sync_push()` sends no stock, price or listing; the rows wait and go out once Commerce is on. The marketplace goes on selling the figure it was last told, so its listings are closed there. Pausing the account here does not stop it: it only leaves its orders out.
- An order that comes in is written as always (stock included) and named once by the alert "A marketplace sold while Commerce is off", as the bell's order rows are not shown then.

## Where is it said?
- Site Settings › Ecommerce, one sentence under the switch, before and after the save (`pg_shop_switch_goes_on_sentence()`); the help line says to take products off sale instead to stop only new sales.
- Subscriptions: a warning with the count (`pg_shop_off_subscriptions_line()`), active and past due.

## Who decided?
- Owner (2026-12-25): two states, renewals wait (`workflow/decisions-made-product-367.md`, #20623).

Tests: `tests/subscription_renewal_shop_off_test.php`, `tests/shop_closes_down_test.php`.

Related: docs/memory/commerce/shop-closes-down-hunt.md, docs/memory/commerce/subscriptions-renewal.md, docs/memory/commerce/marketplace-outbound-layer.md, docs/memory/commerce/counter-sale-overview.md
