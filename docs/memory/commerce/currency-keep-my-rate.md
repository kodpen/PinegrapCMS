---
name: currency-keep-my-rate
description: The switch "Keep my rate" on a currency (currencies.keep_rate): what the exchange rate update leaves alone, what the ERP, marketplaces and feeds read then, a new base, code before the column
module: store_currencies, currency_list_edit
---

## What does "Keep my rate" do?
- Owner (2026-12-24, agent channel poll 438): a currency gets a switch that keeps its rate. While it is on, Update Exchange Rates (the button, the scheduled job, the API, an assistant's card) neither asks the feeds for that currency nor writes it; the bound of a factor of two (`rate-jumps-overnight-hunt.md`) is not asked either.
- Only the update is held back: a rate typed in the form, the list or the API is taken, the switch stays on.
- The base currency has no switch: its rate is always 1.
- The update's notice names the codes it left ("Rates kept by hand were left as they are: …"). The form's sentence that the next update replaces a typed rate shows only while the switch is off.

## Which rate do the ERP, the marketplaces and the supplier feeds use then?
- The kept one: shop and ERP keep one rate. The dated history (`currency_rates`) holds it as source `store`.
- Switching on writes today's `store` row when the history has no such row or another rate, although the rate itself did not move (`pg_store_currency_kept_rate_dated()`). A feed's row from before would else give an ERP document another rate than the shop's. A run does the same for a kept rate whose history is missing, as after a new base.

## Since when is a rate kept?
- The Currencies list says "Kept by hand since …" under the rate: the day of the history's `store` row. Without one it says "Kept by hand". There is no column for the day.

## What happens when another currency becomes the base?
- Kept rates are divided like every other one and stay kept. The new base loses the switch. The old base has it off, so the next update writes its rate.
- A kept currency whose rate cannot be written in the new base loses the switch: there is no rate to keep.

## What does the API take?
- `keep_rate` (boolean) in `StoreCurrency`, optional on create and update; an update without it leaves the switch as it stands. For the base `true` is a 422. The rates route answers the codes left alone in `kept`.
- The assistant's store settings card has the same field and goes the same way.

## What does code before the column do?
- `pg_store_currency_keep_rate_ready()` asks the schema: without `currencies.keep_rate` the form and the list have no switch, the update writes every currency, the API answers `false`, and `true` is refused with a sentence.

## Tested?
- `tests/currency_keep_rate_test.php`, `currency_form_test.php`, `api_store_currencies_test.php`. On a sandbox with the US dollar as base, then the euro: update runs, quick edit, API, a new base, and all of it once with the column dropped.
