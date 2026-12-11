---
name: decisions-made-product-208
description: Decisions made, product part 208 (2026-12-11): the accountant gets a screen of their own and is invited from there; which features of another invoice tool are taken
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-207.md`.

## What did the owner ask? (owner, 2026-12-11, said to the architect directly)
- How it came up: he showed a release note of an e-invoice tool for online sellers. Its items: a screen for the accountant, who is invited and then reads and exports the invoices himself, with a period summary and an export made ready with the invoices' PDFs; one more e-invoice provider; invoices for precious metal sales at the day's price; Etsy orders taken in from a CSV file with their addresses; Trendyol micro export orders without VAT; two items for shops on another shop system.
- Owner (2026-12-11): "bu özelliklerden işe yararları alalım özellikle mali müşavir ekranı mantıklı geldi bana".

## What is taken, and what is the architect's part?
- Architect (2026-12-11): the accountant's screen is taken, as the plan `erp-accountant-screen`. Much of it is there: the accountant pack (`erp/erp-accountant-pack.md`) and the read-only right (`erp/erp-readonly-accountant-right.md`).
- What is missing is what the owner liked: the period read on the screen itself (its figures, its sales and purchases) before any file is built; an invitation made on that screen, where today a user is created and a switch found on Edit User; the accountant landing there after the sign-in.
- The figures on the screen come from `erp_accountant_collect()`, the pack's own source, so screen and workbook never differ. No schema change: an invitation writes the two rights the user row already has.
- An invitation never changes an account that exists: an address a user already has is refused, with a link to that user. "Remove access" clears the two rights and never deletes the user. Both are written to the Site Log.

## What is not taken, and why?
- Precious metal invoices: one trade's need (a special base invoice); both e-document drivers refuse the type (`erp/erp-isbasi-invoice-payload.md`).
- The items for another shop system: the shop is Pinegrap itself.
- One more e-invoice provider: not by that note's choice. Which provider comes third is the owner's to say and needs his account with it, since a provider's addresses are never guessed (`erp/erp-edoc-driver-layer.md`). The open e-document work: `plans/erp-parasut-open-work.md`, `plans/erp-edocument-leftovers.md`.

## What comes later?
- Etsy addresses from Etsy's own order file: an application made in Turkey gets no buyer address, so its orders stand without one (`commerce/etsy-orders.md`). A file read that fills the address of orders already imported is worth a step. It waits for a real file from a shop: its columns are never guessed.
- Trendyol micro export: a package's line is taken with VAT inside (`commerce/trendyol-orders.md`) and no driver sends an export invoice. It waits for a seller in that programme and a read of Trendyol's document.

Related: docs/memory/plans/erp-accountant-screen.md, docs/memory/erp/erp-accountant-pack.md, docs/memory/erp/erp-readonly-accountant-right.md
