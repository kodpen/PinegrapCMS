---
name: erp-parasut-one-piece-card
description: A line sent to Paraşüt as one piece (a price finer than a hundredth) goes on a card of its own, PG-<id>-SUM, without stock: where its id is kept, how it is found again
---

## Which card does a line of one piece go on at Paraşüt?
- A product's line whose price is finer than a hundredth goes as one piece at its total (`erp-fine-unit-price-services.md`), on a second card of the product with the code `PG-<product id>-SUM`, as at İşbaşı (`erp-isbasi-product-card.md`). The goods' own card (`products.parasut_product_id`) is neither used nor changed by it; the product's ordinary lines, on the same invoice too, stay on it.
- Symptom before: 8,430 screws at 0.085 took 1 out of the tracked card there, and the invoice deleted there gave 1 back.
- The card carries the product's name as it is, because the e-document may show it, no sales price and `inventory_tracking` false. It is opened by the first such line, at that line's VAT rate.
- A line without a product, or of one deleted from the catalogue, goes on the default product/service as before.

## Where is its id kept, and why not beside the other?
- In `config_text`, one row a product: `parasut_one_piece_card_<product id>`. E-Shipment, the stock step and the opening stock read `products.parasut_product_id` as the goods' card, so the second one must never stand there.

## How is it found again and not opened twice? (`erp_edoc_parasut_one_piece_card()`)
- The kept id, read from the table on every line: a second such line of the same invoice finds the card the first one opened. It is used without asking Paraşüt, so a name, a code or an archive mark changed there does not matter.
- No id kept: `GET products?filter[code]=PG-<id>-SUM`, the code compared again here, a card not archived first. That finds the card of a create whose answer never came. A search with no answer refuses the invoice; one Paraşüt refuses (400, 404, 422) counts as nothing found.
- A card refused for its code (400, 422) is asked for once more without it, as `erp-parasut-product-card-code.md`; such a card is found by the kept id alone.
- Deleted there: the invoice's 404 names it, the id is forgotten and the invoice sent once more (`erp-parasut-stale-kept-ids.md`).
- The card is also a witness of the company (`erp_edoc_parasut_gone_witnesses_of()`).

## What does the stock at Paraşüt do?
- Such a line moves no stock there: the shop takes the goods out of the product's card at Paraşüt by hand. Pinegrap's own count goes down by the whole quantity as for any sale.
- The goods' card opened by an ordinary line of the same invoice starts from Pinegrap's count and that line's units alone (`erp_edoc_parasut_own_cards_taken()`), so both sides agree after the invoice.

## What was not tried?
- No Paraşüt account was at hand (2026-12-26): `filter[code]`, an invoice line on an archived card, two cards of one name, whose name the e-document shows. Tried on a stand-in only.

Tests: `tests/erp_parasut_one_piece_card_test.php` (the driver against a stand-in Paraşüt, `tests/helpers/parasut_one_piece_run.php`).

Related: docs/memory/erp/erp-parasut-product-card.md, docs/memory/erp/erp-parasut-product-card-opening-stock.md
