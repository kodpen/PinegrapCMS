---
name: settings-ecommerce-row-lines
description: Site Settings › Ecommerce, what each folded row says while closed: its line, its pill and when it asks for attention (Payment methods "None", "Connect … in Connections", Product feeds' last build)
module: commerce_settings_fold
---

## What does a row say while the store is off?
- Every pill is Off and no row asks for attention; each line still says the part's own state. Functions: `pg_commerce_fold_<part>()` in `includes/fn/commerce_settings_fold.php`; test `tests/settings_commerce_fold_test.php`.

## What does each row say closed?
- Store: "Next order number 10234 · tax-exempt orders allowed" (the second part only with Tax and Allow tax-exempt on), pill On. Tax on, no tax zone with a country and no rates by country: "Tax is on, but no tax zone covers a country: no tax is charged", amber "No tax zone", attention.
- Payment methods: the methods on by name, in the checkout's order (the card gateway's name or "Cards", PayPal Express Checkout, Pay with iyzico, the redirect drivers, Offline payments). None on: "No payment method is on", amber "None", attention.
- Payment methods needing keys: a method switched on whose keys are not all on Connections (the card gateway, PayPal Express Checkout, Pay with iyzico on iyzico's keys, a redirect driver such as PayTR): "Connect {name} in Connections" for the first in the checkout's order, amber "Not connected", attention (`pg_commerce_fold_unconnected()`).
- Disconnect on a page keeps the switch on; before the 2026-12-06 hunt (#13889) only the card gateway was read and a disconnected PayTR showed as working.
- Shipping: "Off" with its switch off; else "One recipient an order" / "Several recipients an order", then the carriers connected (`pg_carrier_api_connected()`, `pg_label_ready()`).
- Shipping with no enabled method, its end time not passed, whose zone lists a country (`pg_shipping_method_reaches_sql()`): "No shipping method reaches a country yet", amber "None", attention; a missing key is named first.
- Shipping needing keys: with Shipping on, a part switched on whose keys are not on Connections, the first in the card's order (USPS with Verify US addresses on, UPS, FedEx, then the label services): "Connect {name} in Connections", amber "Not connected", attention.
- Shipping's parts are read with `pg_carrier_api_switched_on()` / `pg_carrier_api_ready()` and a label service's `enabled` / `pg_label_ready()`; `pg_commerce_fold_shipping(…, $unconnected)`. Before #16398 such a carrier only left the line, while checkout dropped its rated methods.
- Address autocomplete: the provider's name (`pg_addr_provider()`), or "Off". Switched on with the provider's key not on Connections: "Connect {name} in Connections", amber "Not connected", attention. Stock locations: "3 locations, 1 off", "1 location", or "Not in use"; no pill.
- Gift cards: "Accepted, valid 365 days", "Accepted, never expire", "Off". Rewards: "On: 100 points to the goal", "Off".
- Reference price: the rule's own words; no pill. Affiliate programme: "On, 10% commission" or "On", "Off". Referral programme: "On, 25 TRY for each friend" or "On", "Off".
- Product feeds: "Built today 03:10 · 412 products" (the day and month too before today, on the site's clock), "Not built yet", "No feed is switched on", "{feed}: the last build failed" (amber "Failed", attention, the first feed on whose `error` is set; before the 2026-12-18 hunt it showed the old file's build time), or with the store off "The store is off: no feed is built".

## How are the programmes' figures written?
- Affiliate: the decimal(5,2) column's rate without trailing zeros and with the panel's decimal mark ("%12,5", not "%12.50"), `pg_commerce_fold_affiliate($store_on, $on, $rate, $decimal)`.
- Referral: the reward as its box shows it (`pg_referral_settings_for_input()`, "1.250,00"); any digit but zero is a reward. Before the 2026-11-29 hunt (#12443) `is_numeric()` read "25,00" as none, so a Turkish panel said only "On".

Related: docs/memory/ui/settings-ecommerce.md, docs/memory/ui/settings-fold-rows.md
