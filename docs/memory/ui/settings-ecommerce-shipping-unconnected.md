---
name: settings-ecommerce-shipping-unconnected
description: Site Settings › Ecommerce, the Shipping row asks for a carrier or label service switched on whose keys are not on Connections: which parts, the line and pill, why
module: commerce_settings_fold
---

## Does the Shipping row ask for a part whose keys are gone?
- Architect (2026-12-18, agent channel message 3625): yes. It is the rule Payment methods (#13889) and Address autocomplete (#16354) already keep, not a new one: a part switched on whose keys are not on Connections is said on the closed row.
- Why: with its keys removed, a UPS or FedEx method with a real-time rate is no longer offered at checkout and USPS address verification is skipped, each with only an activity log line; the warning showed only with the card open.
- Found by the hunt of the Ecommerce rows (#16354), which left it because the switch and the keys are on two screens; so are a payment method's.

## Which parts, and what does the row say?
- With the store and the Shipping switch on, the first in the card's order that is switched on and has no keys: USPS (Verify US addresses on), UPS, FedEx (their own switch), then the label services (switch on, keys emptied by Disconnect on their page of Connections).
- The line "Connect {name} in Connections", amber "Not connected", attention: both texts exist, no new translation key. With the store or Shipping off the row is as before.
- A carrier is read through `pg_carrier_api_switched_on()` and `pg_carrier_api_ready()`; `pg_commerce_fold_shipping()` takes the name as the payments row takes its own.

## What stays out?
- The hunt's other two notes: "Cards" listed with no gateway, and the Referral programme on before its upgrade step.
- Not in the code on 2026-12-18; given out as one fix after #16354, red test first in `tests/settings_commerce_rows_hunt_test.php`. Its PR writes the rule into `settings-ecommerce-row-lines.md` and removes this line.

Related: docs/memory/ui/settings-ecommerce-row-lines.md, docs/memory/ui/settings-fold-rows.md, docs/memory/ui/connections-shipping-services-page.md, docs/memory/ui/settings-ecommerce-shipping-stock.md
