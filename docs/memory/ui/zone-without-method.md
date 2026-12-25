---
name: zone-without-method
description: A shipping zone no enabled shipping method serves is said by name: the "No method" pill, the zone form, the warning when a method leaves a zone, the greeting, the set-up step
module: zone_without_method
---

## How is a shop told that a shipping zone has no shipping method?
- The checkout refuses an address that only such a zone covers, as it does a product without a zone ("no way to ship this item to the destination"). The shop is told by zone name and not by product: the cure is one method. "Shippable Without a Zone", its count and `without_zone` keep their meaning (`ui/no-zone-said-early.md`).
- All Shipping Zones: the pill "No method" on the row. Create Zone and Edit Zone: the pill, its sentence and a link to All Shipping Methods under Allowed Countries, and a warning on the list after the save. A zone with no country says "No country" alone.
- Edit Shipping Method: the Delete question, and a warning after a save or delete, name the zones it leaves with no method (`pg_zone_left_text()`); the quick edit of a method's zones says it in a toast. Zones that had none before are not named; nothing is refused.
- The dashboard's greeting (tier 1) and the set-up step "Taxes and shipping" (reason `zones_no_method`, opens All Shipping Methods) name only zones that hold a shipped product on sale: a buyer can meet no other.
- Five names at most, then "+2".

## Which method serves a zone?
- One that is enabled, whose end time has not passed and that is not Protected: `pg_shipping_method_serves_where()` (`commerce_settings_fold.php`), read by `pg_zone_served_sql()` and by Site Settings' `pg_shipping_method_reaches_sql()`, so the two never disagree.
- A start time ahead, business addresses only, or some weekdays alone still serve it: the shop has set the zone up and the checkout opens it by itself. An end time passed never opens again.
- A Protected method counts as none: the checkout offers it only to signed-in users of the role Manager or above, also while logged in as a customer (`get_protected_shipping_method_filter()`). It is a hint: the checkout and staff orders are as before.
- The sentence "A Protected method counts as none: only staff can choose it." stands in the zone's note, in the warning when a method is made Protected (also in the quick edit), and beside "No shipping method reaches a country yet" and the greeting only when a Protected method would reach one (`pg_shipping_method_protected_reaches()`).

## What does a new shop hear?
- One sentence: no zone, zones without a country, or no method at all are each said first and alone. With no method that reaches a country the greeting says that nothing can be shipped, without zone names, and the step keeps "No shipping method reaches a country yet".
- Nothing while the Shipping switch is off, and no greeting or step in a shop with no shipped product on sale (services, downloads, pickup).

## What does the API say?
- `served` (boolean) on a zone of `GET /store/zones` and `/store/zones/{id}`: the same condition, whatever the Shipping switch and the countries say.

## What does it cost?
- With 200 zones, 60 methods and 100,000 products: 3 ms for the unserved zones, 4 ms for those with goods on sale, about 30 ms when they hold only goods off sale. The product is read by a subquery with `LIMIT 1`: MariaDB turns `EXISTS` there into a join over all products (470 ms).

Tests: `tests/zone_without_method_test.php`.

Related: docs/memory/ui/no-zone-said-early.md, docs/memory/ui/product-list-no-zone.md, docs/memory/ui/launch-journey-taxes-shipping.md, docs/memory/commerce/zone-whole-country.md
