---
name: stock-locations-switch-off
description: Stock locations: switching off a location that still holds units or has paid pickup orders waiting is asked again before the save (#19135); why its units stay in the total
module: stock_moves
---

## What does switching off a location that holds units do?
- The save is asked again by the server before anything is written, with the number of products and units there and the paid pickup orders waiting. A location with none of them is switched off at once.

## Why do its units still count in the total?
- Architect (2026-12-23): the total stays the sum of every location, on or off, so no figure of a running shop changes; the shop is told what is left there instead. Taking the units out of the total was not chosen.

Related: docs/memory/commerce/stock-locations-moves.md, docs/memory/commerce/stock-locations-model.md
