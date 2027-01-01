---
name: currency-keep-my-rate
description: The switch "Keep my rate" on a currency (currencies.keep_rate): what the rate update leaves alone, the same figure saved again as today's rate, what the ERP and feeds read, a new base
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

## Of which day is a rate, and how is it made today's?
- Its day is that of the newest row in `currency_rates`, no column. An e-document is refused when that day is more than seven days back (`erp/erp-edoc-lira-rate.md`).
- Architect (2027-01-01): the same figure saved again on purpose counts as today's rate. Before, only another figure was recorded, so an invoice of a shop with a kept lira rate stayed refused after a week.
- On purpose is: in Edit Currency the box "This rate is right today" (typing in the rate box ticks it); in the list's quick edit, the figure written again (Enter on a field nobody wrote in only walks on); over the API, a request that carries `exchange_rate`. An assistant's card with nothing but the stored figure is still refused as no change.
- Opening the page, a save of another field, the switch alone on an already dated rate, and the exchange rate update renew no day. The base currency never gets a row.
- `pg_store_currency_save()` takes it as `rate_today` among its values and writes one `store` row a day. The rate did not move, so marketplace prices and supplier feeds are not worked out again, unless the history held another rate than the shop's.
- The Currencies list says "Kept by hand, rate of …" under a kept rate, Edit Currency "Rate of …" under every rate. It said "Kept by hand since …", which a renewed day would make untrue.

## What happens when another currency becomes the base?
- Kept rates are divided like every other one and stay kept. The new base loses the switch. The old base has it off, so the next update writes its rate.
- A kept currency whose rate cannot be written in the new base loses the switch: there is no rate to keep.

## What does the API take?
- `keep_rate` (boolean) in `StoreCurrency`, optional on create and update; an update without it leaves the switch as it stands. For the base `true` is a 422. The rates route answers the codes left alone in `kept`.
- The assistant's store settings card has the same field and goes the same way.

## What does code before the column do?
- `pg_store_currency_keep_rate_ready()` asks the schema: without `currencies.keep_rate` the form and the list have no switch, the update writes every currency, the API answers `false`, and `true` is refused with a sentence.

## Tested?
- `tests/currency_keep_rate_test.php`, `currency_rate_today_test.php`, `currency_form_test.php`, `api_store_currencies_test.php`. On a sandbox with the US dollar as base, then the euro: update runs, quick edit, API, a new base, and all of it once with the column dropped.
