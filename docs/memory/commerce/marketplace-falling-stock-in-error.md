---
name: marketplace-falling-stock-in-error
description: Marketplaces, a product whose match reads "Not sent" (status error): falling stock still goes out without a price, a rise or a price change does not, and the match keeps its error
---

## Does a sold-out product stop selling on a marketplace while its match is in error?
- Architect (2026-12-24): yes. A refused price or stock line of an approved listing sets the match to `error`; the product stays on sale there, so when its stock falls below what the marketplace has, the lower stock still goes out. Reason: a price change limit must not make the shop sell a piece it no longer has.
- The line carries the stock alone, never a price: the price is mostly what was refused.
- Stock that rises, and a price change alone, are not sent until the operator puts the match right.

## What happens to the error meanwhile?
- It stays: state, message and time are as they were, also after the marketplace accepted the lower stock. An accepted stock says nothing about the price that was refused.

## Which matches are left alone?
- One whose listing was never approved, one that is switched off (paused, or on a paused account) and one with no listing on the other side.

Related: docs/memory/commerce/last-pieces-channels-hunt.md, docs/memory/commerce/marketplace-outbound-layer.md
