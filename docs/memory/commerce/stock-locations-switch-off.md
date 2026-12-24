---
name: stock-locations-switch-off
description: Stock locations: turning off a location that still holds units or has pickup orders waiting is asked again before the save (#19135); why its units stay in the total
module: stock_moves
---

## What does turning off a location that still holds something do?
- Turning its On switch off opens a warning under the table (`pg_stock_location_left_note()`): products and units there, pickup orders waiting, "Transfer its units", and the tick "Turn <name> off anyway" (`stock_location_off[<id>]`). A location with none of them is turned off at once.
- The save decides (`pg_stock_locations_off_errors()`, called by `commerce.save.php`): it counts again for every location the plan turns off (`pg_stock_locations_turned_off()`, `pg_stock_locations_held()`) and, without the tick, marks it and writes nothing on the screen (`pg_stock_locations_off_ask()`). A form that never showed the warning (units came in meanwhile) is refused at the switch with the figures.
- Each location has its own tick; the old default is asked too when another becomes the default in the same save. After its units were moved in another tab the save goes through without a tick.
- A tick and not a second Save press: the Backups card's changed folder asks the same way, and a repeated press answers nothing by accident.

## What is counted?
- Units: rows of tracked products, no bundle and none in the Recycle Bin, as the Stock transfer dialog takes them.
- Pickup orders: those whose shipping method names the location and that wait as the pick waves read it (`pg_pick_waiting_addresses()`): the last 90 days, paid (cash on delivery and free too), no shipped unit, no tracking number. The ship date is not asked: completion fills it in as an estimate.
- Waiting orders keep the place on the order screen, receipts and mails (`stock-locations-pickup.md`); no message goes to their buyers.

## Why do its units still count in the total?
- Architect (2026-12-23): the total stays the sum of every location, on or off, so no figure of a running shop changes; the shop is told what is left there instead. Taking the units out of the total was not chosen. So a shop that turns one off knowingly still shows and sends them as in stock, while the cart takes the product off; a cancelled order's units go back there too.

## Who hears that a cancelled order's units went back to one that is off?
- Architect (2026-12-24, #19439): the units go back to the order's own location, on or off, as the goods most likely still stand there; whoever cancels is told how many units of which product went to which closed location, that they are not for sale there, with a link to the stock transfer from it. A cancel nobody sits in front of leaves the same sentence on the order and in its answer.

## Where else can one be turned off?
- Nowhere: the API and MCP only read locations. None is deleted, and the default stays on, so the last one on cannot be turned off.

## What guards it?
- `tests/stock_location_off_test.php`; a list the card posts must be named in `registry.php` (`lists` of Ecommerce), or every save is refused.

Related: docs/memory/commerce/stock-locations-moves.md, docs/memory/commerce/stock-locations-model.md
