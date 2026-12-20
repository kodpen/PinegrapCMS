---
name: region-district-match
description: pg_sales_map_match_place(): a Turkish district (Gebze, Bodrum) placed on its province for the Visitor map and sales map; shared names; who keeps the province-only matcher
---

## How is a district placed on its province?
- `pg_sales_map_match_place($country, $value)` (`includes/sales_map.php`) tries `pg_sales_map_match_region()` first (province names and `pg_sales_map_aliases()`), then the country's place pack (`commerce/place-packs.md`; TR.json's 973 districts) through the pure `pg_sales_map_district_index()`. Folding is `pg_sales_map_normalize()`: "İSKENDERUN", "iskenderun" and "Iskenderun" are one key.
- Only a country with a region map (`pg_sales_map_region_maps()`, today TR) and a pack gets districts.

## What happens when names are shared?
- A province name or alias wins. A district listed in one province lands there. A name listed in several provinces (26 names: Gölbaşı, Kemer, Yenişehir, Ereğli ..., and "Merkez") lands nowhere rather than on a guessed province.
- No Turkish district folds to another province's name; `tests/sales_map_districts_test.php` pins that, so a new district in TR.json that does fails the test.

## Who uses which matcher?
- `match_place`: the Visitor map card's cities (`dashboard-v2-visitmap-card.md`), the sales map's regions and cities, `pg_sales_map_label()` (so the dashboard briefing too).
- `match_region` (province only): shipping, shipment labels, Kargonomi, the place list (`pg_place_tr_province()`) and `pg_sales_map_country_code()`'s empty-country credit. They ask whether a value IS a province; a district must stay a "no" there.

## What did it fix?
- #17122: Cloudflare's `CF-IPCity` often names the district, so Gebze, Bodrum, Alanya, Tarsus and İskenderun visits matched nothing and got no bubble. A billing state typed as a district now counts on the province too; its region link still filters on the best-selling state spelling, as with aliases, so those orders are not in that link's list.
