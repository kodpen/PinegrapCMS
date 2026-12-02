---
name: zone-fee-help
description: Shipping zone form: the help line under each zone rate and under the Fees card; Edit Product's weight points help
---

## What do the fee help lines say?
- `pg_zone_form_fee_help()`, in the shipping method form's words: each zone rate is "Added to the shipping method's <rate of the same name>", then what that rate does (Base Rate once for each delivery address; weight rate × the product's weight points × quantity; Item Rate × quantity; only items without free shipping).
- Under the Fees card: the zone's rates come on top of every method offered in the zone, and a method's "Skip the first item" never reduces them (`shipping.php` charges the zone for every unit).
- `tests/zone_form_test.php` pins the zone line of the sum in `shipping.php`.

## What does the product screen say?
- Edit Product, under "Primary Weight Points" and "Secondary Weight Points": "Multiplied by the Primary (Secondary) Weight Rate set in Shipping Methods and Zones, and by the quantity." Kept short: the fields stand in a quarter-width column (two per row on a phone).

## What else changed?
- The zones list's headings are whole: "Primary Weight Rate", "Secondary Weight Rate" (columns and sort menu), as on the shipping methods list.

Related: docs/memory/ui/zone-no-country-and-fee-help.md, docs/memory/commerce/shipping-rate-paths.md, docs/memory/ui/shipping-method-no-zone-and-fee-help.md
