---
name: decisions-made-product-414
description: Decisions made, product part 414 (2026-12-27): the Site keeper changes no order by itself; "Follow the orders" watches, tells and hands over
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-413.md`.

## May the keeper change an order's status by itself? (owner, 2026-12-27, poll, message 11253)
- No. The poll asked "Bekçi bir siparişin durumunu kendiliğinden değiştirebilsin mi?"; he chose "Şimdilik hayır: izlesin, haber versin".
- The duty "Follow the orders" watches, tells the person and hands the matter over. No assistant box changes an order, and the test that refuses it stays.
- The step that would have let a marked run change an order's status (SK4d) is not written.
- A marked run's own list holds stock and a product's sale state only.
- "Şimdilik": asked again only when the owner brings it up.

## Which records may a marked run change alone? (architect, 2026-12-27)
- A duty woken by a record's event: that record and the records it points to itself. Any other record it opens becomes a proposal for a person.
- A scheduled duty keeps its list as written.
- This is a condition of the switch that lets a duty run unattended.

Related: docs/memory/plans/site-keeper.md, docs/memory/plans/site-keeper-care.md
