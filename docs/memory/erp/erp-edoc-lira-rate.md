---
name: erp-edoc-lira-rate
description: The lira rate on a Paraşüt or İşbaşı invoice of a shop whose home currency is not the lira: where it comes from, its day, when the document is refused, what the record of the sending says
---

## Which rate do Paraşüt and İşbaşı get?
- Liras for one unit of the document's currency. `erp_edoc_lira_rate($invoice)` (`includes/erp/edoc/lira_rate.php`) is the only place that gives it; no driver reads `exchange_rate` itself. The order screen's Create Invoice (`includes/fn/parasut.php`) asks it too, before the token, with the order's charged rate and day.
- Home currency lira: the invoice's own rate, as before. A document in liras carries none (İşbaşı 1).
- Any other home currency, a document in it: 1 / the lira's recorded rate. `currency_rates` counts home units for one lira (0.025 USD = 40 TRY a dollar), so it is a division, never a multiplication by the recorded figure.
- A third currency: the invoice's own rate / the lira's recorded rate (1.10 USD a euro / 0.025 = 44). One `round()`, `ERP_RATE_DECIMALS` (8) places.
- Until #24062 both services got the rate to the home currency: 1 USD = 1 TRY (#24041).

## Of which day, and what when none is recorded?
- Architect (2027-01-01): the day is the invoice's `exchange_rate_date`, else `issue_date`; the recorded rate is of that day or at most seven days before. Without one the document is refused before any request leaves, in a sentence that says the lira has to be among the shop's currencies.
- The source is the site's feeds or a rate typed by hand on Store > Currencies (Edit Currency or the list's quick edit), the only screens where one is entered. Never the Central Bank: [[erp-money-and-currency]].
- A typed rate is dated today, the same figure typed again too. A lira rate kept with "Keep my rate" and not saved again for over seven days is refused until the shop saves it as today's: [[currency-keep-my-rate]] (tried on a sandbox, 2027-01-01).

## What is written down?
- One Site Log line for a sending with a rate: the document, the service, the rate, the day the lira's rate is of. `erp_edoc_log` keeps the body's first 500 characters only.
- A Paraşüt record left by a try without an answer is taken over only when its rate is within a thousandth of today's figure (`erp_edoc_parasut_rate_held()`); otherwise it is deleted and written again.

## How many decimals do the services take?
- Not known: İşbaşı's documentation says `number` and no more; Paraşüt's could not be opened (2027-01-01). Eight are sent, as a lira shop's rate always was.

## Tested?
- `tests/erp_edoc_lira_rate_test.php`: both drivers' bodies and sends over real recorded rates, no service called.

Related: docs/memory/erp/erp-money-and-currency.md, docs/memory/erp/erp-order-invoice-currency.md, docs/memory/commerce/currency-keep-my-rate.md
