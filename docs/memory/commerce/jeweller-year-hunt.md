---
name: jeweller-year-hunt
description: Bug hunt of a goldsmith with a shop and a web shop (rings by metal and size, engravings, gold price rise, two tax rates, a plain ring sent back): what was fixed, what read clean, what was left
---

## What was walked?
- An Italian shop in euro on the Boutique template (PR #20650): a ring as a variant set of three metals by seven sizes, each with its own price and stock and an engraving form.

## What was fixed?
- A new size added to a variant set after gold alone went up was priced by the set's kept rules, at gold's old price, because most of the set (the other metals) still followed them. It now needs a price ([[variant-set-later-changes]]).
- The ring size guide promised circles "close to true size on most screens"; a phone draws them at about two thirds. It now has a 54 mm line to lay a bank card on ([[designer-blocks-boutique]]). A site made before keeps its own page.

## What read clean?
- Two rings with an engraving each (accents, a heart, a date) through cart, checkout, order page, receipt e-mail and View Order.
- 3.4% on fourteen gold products by Modify Selected; the open cart tells the old and the new price, the placed order keeps its own.
- Gold at 0% beside silver at 22% in one order: tax, shipping split by rate, invoice total and PDF agree.
- Valentine's last order day a shipping method: only a method still in time is offered, and with none the purchase is refused with a message.
- The plain ring sent back: request, approval, parcel, goods into the stock, refund with its tax (90.00 + 22% = 109.80), order "Partially refunded"; the return invoice opens with that ring alone.
- Shop, product, cart, checkout, order and gift guide pages at 390 px.

## What was left?
- Opened without the refund's link, Return an Invoice starts with every line at its full quantity: one ring back is a line set by hand. Not a fault.
- A shipping method that is no longer offered for the chosen arrival date is replaced by the first one that is, which can be "Shop pickup". Seen, not judged.
- Known gaps, no faults: no "cannot be sent back" mark on a product, no declared value on a parcel, no shared wish list, no "hide prices" choice for a gift.
- Not walked: a card the bank asks to confirm, a transfer in two parts, half now and half at the hand-over, repairs, the old ring in part payment, a certificate a stone, an exchange of size, a lost parcel, the year-end count.

## How is it tested?
- `tests/variant_set_change_test.php`, `tests/designer_blocks_boutique_test.php`, `tests/design_template_boutique_test.php`.

Related: docs/memory/commerce/variant-set-later-changes.md, docs/memory/designer/designer-blocks-boutique.md
