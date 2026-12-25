---
name: craft-market-hunt
description: Bug hunt of a craft market that lets its stalls (2026-12-25, #20674): makers in a public list, stalls by date, the waiting list, a day called off, a copied season
module: widgets_order_told, widgets_entity_fields, seo, widgets
---

## What was the area?
- What earlier hunts left between them: an application that becomes a public list entry its owner may correct in part, a place given back that goes down a waiting list, a fee in parts on something called off, a date copied to the next year with everything that hangs on it.
- Walked on a sandbox with the Events and Market templates: stalls as repeating events with one reservation product each, makers as records.

## What was fixed?
- A designed order page and its receipt e-mail showed a date taken off the calendar as if it took place; the classic pages already said it was gone (`order-screen-deleted-event.md`).
- Every event and date on a designed event page named one and the same address, title and description to search engines and shared links (`event-page-head.md`).
- A removed date or an unknown event on that page answered 200 and could be indexed; now 404, and the bare page is `noindex`.

## What read clean?
- Buying a stall for one date, sold out, the waiting list's sign-up, the question before Remove and the notice to the holders; the .ics leaves the removed date out.
- A maker correcting their own entry: text and photo change on the public page and in the list; office-only fields (stall number, featured) posted by hand are ignored.
- Duplicate Event: the copy is unpublished and keeps the removed dates; moving it to next year's first day clears them.

## What was left?
- Not built, so no fault: a plan to choose a stall on, a time to answer for the first on the waiting list, moving an order line to another date, a report of fees by date, opening a new season to last year's makers first.
- sitemap.xml lists the events of a classic calendar page but not those of a designed calendar.
- Not walked: SMS sending, search in a second language, the volunteers' programme, the newsletter (each has its own hunt).

Related: docs/memory/commerce/film-festival-hunt.md, docs/memory/commerce/event-tickets-waiting-list.md, docs/memory/commerce/event-changed-after-sale-hunt.md
