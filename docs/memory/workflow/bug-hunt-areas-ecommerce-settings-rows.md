---
name: bug-hunt-areas-ecommerce-settings-rows
description: Bug hunt of Site Settings › Ecommerce rows (2026-12-06, #13889): Payment methods line, Turkish group filter, gateway rows with the store off fixed; what read clean; #13893
module: commerce_settings_fold
---

## What was the area, and what was read?
- `includes/fn/commerce_settings_fold.php` (every `pg_commerce_fold_*()` line and the pane's helpers), the pane `includes/settings/commerce.php`, its save `commerce.save.php`, the Ecommerce part of `prep.php`, `show_or_hide_ecommerce_payment_gateway()` in `backend.src.js`, and the gates in `screen.php`, `fragment.php`, `settings_pane.php`.
- Tests: `tests/settings_commerce_fold_test.php`, `tests/settings_commerce_rows_hunt_test.php` and the other `settings_commerce_*` tests.

## What was fixed?
- Payment methods row: a redirect driver (PayTR, PayPal Checkout), PayPal Express Checkout or Pay with iyzico switched on whose keys were removed on Connections (Disconnect keeps the switch) was listed as working, pill On. The line now asks to connect the first such method, as it did for the card gateway (`pg_commerce_fold_unconnected()`).
- Product feeds › Leave out these product groups: the filter compared a PHP lower-cased copy with `indexOf`; "İ" lowers to "i" and a combining dot, so "içecek" never found "İçecekler", nor "ışık" a group IŞIK. The ticks carry the name as written and the filter uses `pgListTurkishMatch()`.
- Payment methods with Enable Commerce off: `prep.php` drew Transaction type, Mode, Installment, 3D Secure, protected currency and Surcharge hidden whatever Cards and the gateway said; only a click on Cards showed them. They follow Cards and the gateway now; the script shows Surcharge with Cards.

## What read clean?
- Every row's line and pill against the save: the store off quiets every pill; the tax-exempt part needs Tax; one or several recipients; gift card days blank or 0 never expire; the goal, rate and reward as their boxes show them; the reference rule's default matches the save's.
- The save writes only drawn fields: conditional rows (Photo reviews, Units, Reference price, Labels, Rates by country, protected currency, stock locations, feeds) are saved under the same checks that draw them; seg radios always have one checked; hidden gateway rows still post.
- Role: the pane and its save stay behind `pg_settings_may_open('commerce')` (role ≤ 2) in all three entries; Connections' payment pages ask the same gate.

## What was left?
- #13893: the checkout still offers a redirect method whose keys were disconnected (outside the area).
- Product feeds before the upgrade say "Not built yet" with an On pill while the card says feeds are not available yet; harmless until the upgrade runs.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/settings-ecommerce.md, docs/memory/ui/settings-ecommerce-row-lines.md
