---
name: bulk-price-change-points-to-offers
description: The two bulk price change dialogs say that the change is immediate and stays, and that a sale for some days is better made as an offer; when the line about the missing old price is shown
module: price_history
---

## What do the bulk price change dialogs say about a sale?
- Modify Products (products list, product group screen) and the Catalog Manager's Bulk Edit Products show, under the amount once a price method is chosen, that the change is made at once and stays, and that an offer on a product group is better for a sale of a few days, with the link All Offers in a new tab, so the selection is kept (#20394).
- One text for both: `pg_bulk_price_change_hint()`. Both screens and the offers screen open by the same right, so today everyone who sees the dialog gets the link; the words without a link are for a door with another right.

## When is "A price lowered here shows no old price beside it" shown?
- Under `lowest_30d` and `lowest_10d`: the storefront prints a reference price only beside a price an offer reduced ([[product-reference-price-storefront]]).
- Not under `manual` (Compare-at price): there a compare-at price above the new price stands beside it, offer or not.

## When does an offer not show the old price?
- An offer that asks for a code, or counts per recipient, or whose conditions the cart does not meet, lowers no price on the page. The sentence speaks of the plain sale: no code, a discount on a product group.

## Where does the guide say it?
- The store topic of the AI agent guide, Frequent mistakes.

Related: docs/memory/commerce/product-bulk-price-edit.md, docs/memory/commerce/product-reference-price.md
