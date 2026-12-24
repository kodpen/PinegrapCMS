---
name: api-store-markets
description: GET /store/markets names the ids the product field market_prices is keyed by: each market's name, currency, rounding, status and countries; why Markets has no write route
module: markets
---

## How does a client learn the ids market_prices takes?
- `GET /store/markets` (`orders:read`, MCP tool `store_markets`): every market in the order of Commerce > Markets, each with `id`, `name`, `currency`, `rounding` (`none`, `whole`, `end99`), `enabled` and `countries` (`id`, `code`, `name`). One page. A shop without a market answers an empty list.
- A switched-off market is listed too: `market_prices` on `POST` and `PATCH /products` takes its id, as the "Prices by market" card draws it with the Off pill.
- The rows come from `pg_market_list()`, the list the product fields check a sent id against, so the read and the field cannot name different markets (issue #19877: the ids could only be copied from the panel).

## Why is there no route that writes a market?
- Architect (2026-12-24): read only. A market decides in which currency everybody in a whole country is charged, so it is made and changed on the Markets screen by a person, as the settings are.
