---
name: decisions-made-product-419
description: Decisions made, product part 419 (2026-12-28): a new US site's shipping samples, legal documents by country, the canvas lock, bank statement currencies, a proof answer's bell, lines with no withdrawal
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-418.md`.

## What do the weight-point shipping methods of a new United States site cost? (architect, 2026-12-28, #22503)
- Before: UPS 5-Day Ground, UPS 2nd Day and Parcel Post had only a rate per weight point, and no template product has weight points, so a new shop shipped them free.
- Decided: in the region file `default.php` the three get a sample base rate beside their rate per weight point, in the order of their speed around Regular and Express Delivery. The classic sample site's rows the same if its products have no weight points. No running site is touched.
- Not chosen: only the two flat methods switched on, which leaves three methods for a shop to find.

## Do a new site's checkout legal documents follow its language or its country? (architect, 2026-12-28, #22504)
- The country: on when the new site's country is Türkiye, off elsewhere, on every new-site path. A path that names no country takes the language's home country from the function the region uses. A backup, an upgrade and running sites as before. The KVKK notice's switch of a new site goes the same way where the same step sets it.
- It replaces the architect's rule of 2026-12-11 (the language), taken when the installer asked for no country: a Turkish site for Germany made its buyers accept documents that name Turkish law, an English one for Türkiye sold without them. The reason was always the law the seller is under.

## Does the Artifact Canvas's lock guard a layer's look? (architect, 2026-12-28, #22507)
- Yes, as it does in Adjust, for the eraser and for the assistant. A selected locked layer's controls in the panel are off, with one line that says it is locked and an Unlock button. A change that was refused never becomes the style of the next new text.
- Before: a locked sticker took a new colour and any locked layer a new opacity, while a locked text ignored the change and handed it to the next text.

## What becomes of a bank statement's lines in another currency? (architect, 2026-12-28, #22510)
- The column screen offers a Currency column. One rule for it and for a currency in the amount's own cell: lines of another currency than the account's are left out, counted and named by currency before the person confirms; a file with no line in the account's currency is refused with both currencies named. An empty cell: `decisions-made-product-431.md`; the balance is checked over the lines kept.
- Why not refuse the file whole: the file of an account with several currencies is common and honest.

## Does the bell of a proof answer carry the buyer's words? (architect, 2026-12-28, #22453)
- No. It says which answer it was ("Proof approved", "Proof to change") with the order's number; the buyer's own text stays on the order, one press away. Why: a bell row would outlive an erasure of that person. The rule it belongs to: `decisions-made-product-416.md`.

## Can a donation or a payment on an account be withdrawn from online? (architect, 2026-12-28, #22442)
- No. A gift is no purchase and a payment on an account settles an earlier debt: both lines are shown with their reason and cannot be chosen; the shop can still give either back by hand. `pg_withdrawal_line_exempt()` answers for every reader, and an order of such lines alone offers no withdrawal.
- The reason is of its own kind, not a code of article 16, and nothing is asked at the checkout. A line whose kind cannot be read has the right.

Related: docs/memory/platform/install-region-shipping.md, docs/memory/commerce/order-legal-documents-install.md, docs/memory/ui/image-editor-layers.md, docs/memory/erp/erp-bank-statement-column-guess.md, docs/memory/commerce/product-withdrawal-mark.md
