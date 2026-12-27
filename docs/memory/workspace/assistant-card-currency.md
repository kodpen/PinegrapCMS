---
name: assistant-card-currency
description: A sum the person names in another currency on an assistant's change card: the currency given with propose_change, the site's own conversion, the "Converted" row, what is asked and never converted
---

## What happens when a person names a sum in a currency that is not the shop's base?
- "100 TL üzeri kargo ücretsiz" in a shop in dollars: the assistant gives the figure as it was written with `currency: TRY`, the site converts it at its own rate and to its own smallest unit, and the card has the row "Converted": "₺100.00 = $1.94 (1 USD = 51.604 TRY)". The model reads the same row and is told to say it.
- Before, the figure went onto the card as dollars, about fifty times too much, while the words said lira (#22202).
- `ws_changes_input()` converts, for every door: `propose_change`, a chain's step, a bulk change (set, add, values, rows), a job, Claude's answer, `workspace.changes.propose`. The pair and the rate stay on the change's item (`named`), so the card says the same after the rate moves.

## Why does the site convert, and not only refuse?
- A plain refusal leaves the arithmetic to the model, which then writes a figure with no trace of its rate. Converted by the site, card and words have one source.
- Where the currency is not clear the assistant asks first; the guide and each refusal say so.

## What if the model leaves the currency out?
- `ws_change_currency_unsaid()` holds the amounts against the person's line. A figure they wrote as "100 TL", "₺100", "1.000 lira", "5 bin TL" is refused in any other currency, also when the call says it is dollars. An amount without a currency is refused when the line names another one only.
- A line that names no currency ("evet") takes that of the newest earlier line of the talk that does (`ws_ai_lines_before()`). A bare figure, or one in the shop's currency, is never asked about.
- Read in Turkish and English beside every currency's code, sign and name in the shop. A code in small letters counts only after a figure ("try to set…"). "Pound" is left out: it is a weight too.

## Which amounts are asked for and never converted?
- Money of a document or a market with a currency of its own: an order's refund, a return, an ERP quote's or invoice's lines, a payment, a price by market, a money cell of a table or a board. The refusal names the currency to ask in; an ERP document can be written in the other currency with its field `currency`.

## Which kinds hold an amount, and how does a new one join?
- `ws_change_currency_holds()`: a field of the sort `money` joins by itself. Any other sort goes into `ws_change_currency_sorts()` with its walk in `ws_change_currency_walk()`, a list of lines into `ws_change_currency_line_fields()`. `tests/workspace_change_currency_test.php` reads the whole catalogue and fails for a sort nobody classed and for a guide that speaks of minor units without one.

## And a text customers read?
- An offer's Message and a shipping method's description are refused while they name a sum in another currency than the amounts of the same change; the refusal lists those amounts as the card writes them.

## What does a shop with one currency see?
- Nothing: no line in the guide, no parameter, no check, no query beyond the list of currencies.

## What is left out?
- A flow's or a scheduled action's draft (`propose_scheduled_action`, `propose_flow`) opens on the Flows canvas with its amounts in boxes under the shop's currency; the person's words are not held against it.

Related: docs/memory/workspace/assistant-money-told.md, docs/memory/workspace/plain-field-markup.md, docs/memory/commerce/order-charged-currency.md
