---
name: shop-return-period
description: Until which day a line may be returned: the legal period by the shop's country and the shop's own return period, one function for every reader, how an old number starts to count
module: return_period
---

## Until which day may a buyer return a line?
- Until the later of two days, both counted from the day the address was delivered: the legal period of the shop's country and the shop's own return period (Site Settings, E-Commerce, "Returns and cancellation").
- `pg_return_period_days_of($delivered)` (`includes/fn/return_period.php`) alone answers; `pg_return_window()` calls it, so My Account, the staff screens and the API read the same day. Never add days to a delivery date elsewhere.
- The day of delivery is read in one place too: `pg_return_delivery_state()` ([[order-returns]]).
- The setting is read live, no order keeps the period it was placed under: a shorter one also shortens the time of orders already placed, never below the legal period. The field's help line says so (#23049); before, a shop that ended a longer holiday period learnt it from its buyers.
- The legal documents (right of withdrawal card and text) read the legal last day alone: a longer period of the shop is its own promise, not the law ([[order-withdrawal-deadline]]).

## Which countries have a legal period?
- One array, `pg_return_legal_countries()`: EU and EEA, United Kingdom, Türkiye 14 days; Brazil, South Korea, China 7. Each entry has its law and the day it was read in a comment; a country is added in one line, and only with a law that proves it.
- There the number is shown, not edited: the shop cannot go below it. Elsewhere "Legal return period" is the shop's own number, 14 at first.
- The shop's country is the organization's country, else the merchant country typed in the SEO settings; a name or a code, one the software does not know is passed over (`pg_return_shop_country()`, [[shop-country]]).
- An own period of 0 is "no returns beyond the law": the legal period stays.

## What does a shop that ran before notice?
- Nothing until it saves. The old number (`config.merchant_return_days`, once the SEO screen's "Return Window") stands in the new field with a note; until E-Commerce settings are saved every reader keeps 14 days and the page markup keeps the old number.
- Saved is told by the `config_text` row `return_period_days`; no column was needed. The save writes the old column too, so what read it still finds the number.
- System Status has a row until then, only where an old number is stored. The SEO screen points to the new place and no longer writes the number.
- Any save of the E-Commerce screen is that save, which is why the note stands beside the field.

## What is a search engine told?
- The same number as the shop keeps: the return policy in the product markup (`pg_product_merchant_jsonld_parts()`) reads the longer of the two periods once saved.
- An own period left empty: the markup tells nothing. A 0 beside a legal period: the legal period is told.
- Fees (`pg_return_fees_told()`): free only when the buyer never pays, else the customer's responsibility; until the save, the old `merchant_return_fees`.

## Who pays for sending the goods back?
- See [[shop-return-shipping-payer]]: two settings saved with the period, one function.

## Not here
- A product or a group with a period of its own (no returns on hygiene goods, 30 days on shoes).

## Decision
- Owner (2026-12-25, poll 498): "Evet, kaydedilince geçerli": the shop's number is the real rule, from the day it is saved.
