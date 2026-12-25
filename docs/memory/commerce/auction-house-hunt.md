---
name: auction-house-hunt
description: Bug hunt of an auction house (2026-12-25), a catalogue of lots, written bids by form, results typed in, buyer's and seller's papers: what was fixed, what read clean, what was left
module: widgets_list_search, import_cell
---

## How does an auction house run its sale on Pinegrap?
- The software has no bidding on the site: the house takes written bids by a form and sells in the room. Lots, makers and sales are three forms tied by Reference fields; the bid form names the lot by one.
- Walked on a sandbox from the Art Gallery template: 200 lots, English and French, a British site.

## What was fixed?
- A list's search box found no lot by its maker's name: a Reference field stores a code, and the code was searched (`designer/form-list-search-reference-titles.md`).
- A catalogue sorted by maker stood in the order of the codes, no order a reader could see (`designer/form-list-sort-reference.md`).
- A number typed `100’000` (the apostrophe a phone types) or with a French narrow space was refused in a form, and in a list's address filter found nothing (`core/import-cell-reader.md`).

## What read clean?
- Catalogue: lots in number order, address filters by maker, medium and estimate, paging, a French search that mixes a translated word with a name, a sale without lots, an earlier sale's page. A list prints hammer prices and, by a value condition, "Unsold" for a lot without one.
- A withdrawn lot leaves list, search, sitemap, feed and the bid form's choices at once; its page answers 404 and the bid form opened with its code has no lot chosen.
- Bids: a bidder sees their own alone in list, feed and record; the mail to the staff names the lot and answers to the bidder.
- Results by Import Submitted Forms, "Correct existing records", found by lot number: 200 lines in under a second; "unsold", an amount with a currency sign, and a lot named twice are left out with their reason.
- Papers: a contract of 1,600,054.60 signed by guest link at 390 px; an invoice of the hammer price at 0% and the 22% premium at 20%, due in ten days, on form, PDF, VAT report and aging; the seller's settlement less commission and photo cost with its letter; a lot in two halves; a buyer who is also a seller; an unpaid sale cancelled.

## What was left?
- Designed pages print a number field as stored, `125000` and `12500.50`, on a French page too: #20586, needs a decision.
- "Is less than" reads an empty number as 0, so unsold lots stand in "hammer below 1,000" (decided).
- Not walked, read in other hunts' files: the unsold piece sold once in the shop, parcels abroad, bookings, photos sent by a visitor, card payments, receipts.

Related: docs/memory/commerce/one-piece-shop-hunt.md, docs/memory/commerce/second-hand-shop-hunt.md, docs/memory/erp/car-dealer-hunt.md
