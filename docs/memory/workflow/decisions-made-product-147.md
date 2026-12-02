---
name: decisions-made-product-147
description: Decisions made, product part 147 (2026-12-02): a tax or shipping zone that lists a country and none of its states covers the whole country; a zone that names the state still wins
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-146.md`.

## Whom does a zone cover that lists a country and none of its states? (owner, 2026-12-02, agent channel poll 29, message 417)
- Before: once a country had rows in `states`, a tax zone or a shipping zone matched a buyer of a known state only when it listed that state. A zone that listed the country alone matched nobody there: no tax was charged, no shipping method was offered.
- So a shop that added Turkey's provinces as states lost the tax of its "Türkiye" zone, and a state added later stayed outside until it was put into every zone by hand. No screen said so; `commerce/place-packs.md` left filling `states` out for this reason.
- How it came up: the architect's tour of Commerce › Tax Zones on 2026-12-02.
- The question, with the ways offered: the whole country; as it is, with warnings on the screens.
- Owner: "Ülkenin tamamını".
- Decided: a zone that lists a country and none of that country's states covers the whole country; where it lists states of the country it covers those states only. An address whose state a zone names is in that zone as before; the zone that covers the whole country is for an address whose state no zone names. Tax zones and shipping zones alike.
- Running sites: only an address that is in no zone today changes: it starts to pay the tax of a zone that lists its country alone, or to be offered that zone's shipping methods. The update tells the administrators once which zones now cover a whole country.
- Architect (2026-12-02): an address with no state, or with one the site does not know, takes the zone that covers the whole country first and then, as before, any zone that lists the country; of several tax zones on one level the oldest is charged. The ERP's rates answer as the checkout does. Naming one state of a country in a zone narrows the zone to that state there, and the form says so.
- Not changed: a zone of 0 still counts as a zone; a product's own rate; Rates by the buyer's country for an address in no zone; the link tables.
- Built in: `commerce/zone-whole-country.md` (the lookups, the ERP, the update's notice), `ui/tax-zone-overlap-notice.md` and `ui/zone-no-country-and-fee-help.md` (the forms' help line under States).

Related: docs/memory/workflow/decisions-made-product-146.md, docs/memory/commerce/zone-whole-country.md, docs/memory/commerce/product-tax-rate.md, docs/memory/commerce/place-packs.md
