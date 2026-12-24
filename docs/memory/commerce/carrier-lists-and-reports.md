---
name: carrier-lists-and-reports
description: The delivery problems list, its filter, the API's shipment list, the carrier scorecard and the measured times read the carrier View Order names: a PHP walk or one SQL expression
module: shipping, delivery_problems, delivery_scorecard, delivery_tower_passes
---

## How do a list, its filter and a report read it?
- The delivery problems list and its carrier filter, `GET /shipments/problems` and its `carrier`, the carrier scorecard with `GET /reports/delivery`, the nightly summary and the hourly problem pass name the same carrier as the screens above.
- Symptom (#19926): they read the row's own carrier alone, so a parcel View Order called DHL had an empty carrier in the list, was not found by the filter DHL, and stood under "Carrier not known" on the scorecard. A carrier typed "DHL" and the key `dhl` were two scorecard rows.
- A walk over every parcel (scorecard, summary, pass) joins `shipping_methods` by the method's id and hands its rows to `pg_shipment_carriers_shown()`; the pure rule is `pg_shipment_carrier_shown()`, and a method's spelling is read once a request.
- A list that filters or pages by carrier uses one SQL expression in its SELECT, its WHERE and its filter's options: `pg_shipment_carrier_sql($from)`. Methods and codes are read by the PHP rule and written in as ids and codes; only a number's shape is read in SQL (`pg_shipping_carrier_sql_pattern()`), and only without a default carrier.
- The expression holds no `?`: `db_q()` takes one as a placeholder also inside quotes, so codes are hexadecimal and an optional character is `{0,1}`.
- 100,000 parcels, 10,000 problems (MariaDB): list 0.04 s, filtered 0.06 s, scorecard 0.95 s (0.77 s before), summary 0.37 s, pass 2.7 s; every join by primary key.

## Which lists keep another carrier?
- The pickup request groups labels by service and the carrier on the parcel's row: a guess from the number's shape would book a second pickup.
- The tracking job and the carrier webhook read the row's own carrier: they compare the service's answer with it to decide what to write; the marketplace link reads the code alone (`shipment-method-carrier.md`).
- Nothing measured is kept under "Carrier not known": the scorecard is read on every view, and the nightly summary, which left such parcels out, is rebuilt whole the next night.
- Pick waves group addresses not sent yet by the carrier chosen on the method, and their choices are read from the same column.

Test: `tests/shipment_method_carrier_test.php`, `tests/delivery_problems_test.php`.

Related: docs/memory/commerce/shipment-method-carrier.md, docs/memory/commerce/delivery-tower.md
