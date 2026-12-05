---
name: carrier-label-shippo-rate-pick
description: Shippo driver: a rate's price is amount (sender's currency), an asked service level not offered buys nothing, label() gives the format it was made, refusal lists read as sentences (#13665)
---

## Which amount is a Shippo rate's price?
- `pg_label_shippo_rate_amount()`: `amount`/`currency`, the price in the sender's country's currency, which Shippo charges. `amount_local`/`currency_local` is the same price in the recipient's country's currency (Shippo reference, Rate object) and is read only when `amount` is missing.
- Used by rate() quotes, the rate create() buys and the label price (`erp/erp-order-profit-label-price.md`).
- Why: before #13665 the local amount came first. A US shop's quotes to Germany came in EUR and checkout dropped them when the shop kept no EUR exchange rate (`shipping-label-checkout-rate.md`); the label price was the recipient's currency, not what was paid.

## Which rate does create() buy?
- The rate of the asked service level (shipment `service`, from the linked method; else the account's `service`), compared case-insensitively.
- An asked level Shippo does not offer for the parcel is no rate: create() fails plainly with "Shippo offers no rate of the service level … for this shipment." and buys nothing, as Geliver does.
- Why: before #13665 the cheapest other service was bought silently, while the customer may have paid for the asked one at checkout.
- No level asked: the cheapest by `pg_label_shippo_rate_amount()`.

## In which format does label() answer?
- In the format Shippo made the label (`label_file_type` of the transaction), whatever format is asked; the answer's `label_format` names it, and every caller reads it from the answer.
- Why: a label row whose download failed at purchase has no format, so the store asks the driver's first format (`pdf`). Shippo cannot redraw a label, and the old refusal ("Shippo made this label as ZPL.") left a ZPL label unprintable for good.

## How does a refusal read?
- `pg_label_shippo_error_texts()`: a plain list answer (`["Invalid token."]`) and the form-wide keys `__all__` / `non_field_errors` give their sentences alone, never ": Invalid token." or "__all__: …". Fields keep their path (`address_to.zip: …`).

## How is it tested?
- `tests/carrier_label_shippo_test.php`: the sender amount and the lower quote, the pick by amount, the asked service not offered, the ZPL label printed after a failed download, the list and form-wide refusals.

Related: docs/memory/commerce/carrier-label-shippo.md, docs/memory/commerce/carrier-label-rate.md
