---
name: api-stock-location-closed
description: A stock location closed to sale in the external API and MCP: POST /inventory/locations/{id}, its refusals, what a stock change there answers, what is announced
---

## How does the API close a location to sale?
- `POST /inventory/locations/{id}` (`inventory.location_update`, `inventory:write`; MCP tool `inventory_location_update`) with `closed_to_sale` true or false: the settings card's writer (`commerce/stock-locations-closed.md`). Only that field; name, address and the on switch stay on the card.
- Refusals: 409 `location_default`, 409 `location_in_use` (the message names the shipping methods), 503 `service_unavailable` before step 11.0.373.
- StockLocation carries `closed_to_sale`.

## What does a stock change there answer?
- One that would take units (set to less, a negative adjust): 409 `location_closed`, a batch item `closed`, in a dry run too. Adding units is allowed; `quantity` (what is for sale) stays, `location_quantity` moves.
- `POST /inventory/transfer` takes units out of it and into it; `total` then changes, `inventory.changed` (source `transfer`) is announced and the marketplaces are queued.
- `GET /inventory` still lists the units there, so its `locations` can add up to more than `quantity`.
- `stock_put_back_notes` on an order has the reason `location_closed`.

Related: docs/memory/api/api-inventory-locations.md
