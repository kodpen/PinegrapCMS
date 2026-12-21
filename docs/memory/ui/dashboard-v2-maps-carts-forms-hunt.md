---
name: dashboard-v2-maps-carts-forms-hunt
description: Bug hunt of the new dashboard's Visitor map, Sales map data, Recovered carts, Form submissions and Ecommerce summary (2026-12-21): two fixes, what read clean
---

## Which area was it?
- `includes/dashboard/v2/cards/` visitmap.php, recovery.php, forms.php, shop.php and `includes/sales_map.php`, after #17134 (districts on their province) and #17144 (Recovered carts to the same hour). Opened on a sandbox at 1,440 and 390 px, light and dark, with no data and with visits, orders, submitted forms and cart touches. Tests: `tests/dashboard_maps_cards_hunt_test.php`.

## What was fixed?
- Sales map: a region's tip named a city once per state spelling ("Gebze, Gebze" for Kocaeli, "Alanya, Alanya" for Antalya), pushing a real city out of the three (`dashboard-sales-map-data.md`).
- Visitor map: a site whose countries row is coded "TÜRKİYE" read every visit as abroad ("abroad 100%") and drew the world map (`dashboard-v2-visitmap-home.md`).

## What read clean?
- Recovered carts: the windows up to the same time of day, the change only with a revenue before, the empty line when no cart was left, See all only with the Visitors right, the channel rows.
- Form submissions: the counting query's parameters (both sums, then the window), the period before ending at `before_to`, rows by form name with content forms last, the waiting tag and its link.
- Ecommerce summary: Today set against yesterday to the same time (checked on the sandbox with two of yesterday's orders before that time: "down 45%"), the seven bars, the Stock tiles.
- Visitor map: districts on their province, foreign country ahead, the empty and no-location states. Sales map: regions of one province under several spellings land as one row with the summed revenue.

## What was left?
- Nothing opened. A US-style shop whose orders mix "TX" and "Texas" would list two "Texas" regions (the key is the folded typed value, the name comes from the states table); no source mixing them was found, so it was not changed.

Related: docs/memory/ui/dashboard-v2-visitmap-card.md, docs/memory/ui/dashboard-v2-change-same-hour.md, docs/memory/ui/dashboard-v2-forms-card.md
