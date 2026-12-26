---
name: decisions-made-product-391
description: Decisions made, product part 391 (2026-12-26, owner): a new shop in Canada starts with the federal tax in every province; a provincial sales tax is added by the shop where it is registered
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-390.md`.

## Which taxes does a new shop in Canada charge on its first day? (owner, 2026-12-26, agent channel poll 546, message 8902)
- Asked: "Kanada'da yeni kurulan mağaza ilk gün hangi vergileri alsın?". Owner: "Federal hazır, eyalet vergisini mağaza ekler".
- Before: Canada's region file wrote currency, time zone and provinces, no tax zone at all (`platform/install-region-own-states.md`).
- Rule: the installer writes a tax zone for each of the 13 provinces and territories with the federal tax alone: GST 5 %, or the province's HST where it has one. The provincial sales taxes of British Columbia, Saskatchewan, Manitoba and Quebec are not written into a zone.
- Why: a registered seller charges GST or HST by the place of delivery in every province, while each of those four taxes asks for a registration of its own in that province. A shop that charges too little in its own province mends it itself; a shop that collects a tax it holds no registration for cannot.
- The choices refused: all taxes written and the shop deletes what it is not registered for; all written but switched off (a tax zone has no switch).

## How does the shop learn of the provincial taxes? (architect, 2026-12-26)
- The four provincial taxes stand in the region file as data, each with its rate, its name and the day it was read at the tax office's page.
- The tax zone list tells a shop in Canada, with each rate: "Registered for a provincial sales tax? Add it to that province's zone." The sentence stands only while such a zone holds no provincial part.
- A running shop is not changed: the rule is for a new installation.
- Looked up (2026-12-26, canada.ca, the Canada Revenue Agency's general guide for registrants and its place of supply memorandum): a small supplier under 30,000 dollars a year need not register; goods are supplied in the province they are delivered to. Not confirmed on an official page: British Columbia's rule for a seller of goods outside the province.

Related: docs/memory/platform/install-region-own-states.md, docs/memory/plans/named-tax-parts.md
