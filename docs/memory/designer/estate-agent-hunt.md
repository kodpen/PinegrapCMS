---
name: estate-agent-hunt
description: Bug hunt of an estate agent who sells and lets houses for their owners (2026-12-28, #22986), from the listing to the commission invoice: what was walked, fixed, read clean and left
module: widgets, record_files, user_left_behind, user_held
---

## Which story was walked?
- An agency of three agents on the Real Estate template, on a sandbox at 1440 and 390 px: 40 houses from a CSV with prices above a million, monthly rents and a house without a price, the lists and their address filters, enquiries, viewings booked online, a second language, an agent's own rights, an agent who leaves.

## What was fixed?
- A house with an empty price number (its label says "Price on application") was listed under "price up to 1200": its empty text was compared as 0. A record without the number is now neither below nor above one, in a list and for its files (`form-list-url-filters.md`).
- The questions before an agent's account is deleted or disabled said nothing of the houses that agent is Form Editor of. They name the number now and lead to the list where the bulk "Form Editor" gives them on (`core/user-held-records.md`).

## What read clean (tried)?
- A CSV of 40 houses and a second one that corrects them by Title; the public lists, page 9 of 3 (404, noindex), a shared address with filters, a filter nothing matches (noindex), the sitemap.
- An online viewing carries the house into its notes; two visitors after the same hour: the second reads that it was just taken and picks another time.
- One person asks about two houses in a row: two requests, each with its house.
- The lists, the house's page and the booking under the prefix `/de/`: links, canonical and language stay in that language.
- The weekly mail's records box and the feed hold the houses the filter names.

## What was read only?
- The commission invoice, a contract of two signers, an evening with limited places and the month's figures: their own hunts cover them (`erp-quotes-hunt.md`, `event-reservations-hunt.md`, `month-figures-hunt.md`); the document totals are 64-bit, so a house of any price fits. No fault was looked for beyond that.

## What was left?
- The classic (not designed) lists compare every field as text and know no number field.
- A house's price number and its label are two fields: one changed alone leaves the other as it was.

Related: docs/memory/designer/listing-until-sold-hunt.md, docs/memory/platform/landlord-rents-flats-hunt.md, docs/memory/core/housing-estate-year-hunt.md
