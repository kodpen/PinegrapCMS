---
name: bug-hunt-areas-shipment-labels
description: Bug hunt of shipment labels (2026-12-05, #13601): three faults fixed (sweep backlog, pickup of parcels handed over, Create Labels on shipped addresses), what read clean, what was left
module: shipment_labels
---

## Which area was hunted?
- `includes/fn/shipment_labels.php` whole: storage and file names, driver pick and chooser, create check and lock, the unclear failed row, return labels, customer download, document and headers, SVG page and PDF, sweep, cancel, bulk create, PDF and ZPL, pickup. Earlier hunts: #10795 (labels), #12952 (pickup, `bug-hunt-areas-carrier-pickup.md`).

## What was fixed?
- The daily sweep took 500 rows and waited a day for the rest: a store making over 500 labels a day kept files with addresses past 30/90 days. A full batch now lets the next tick go on (`pg_shipment_label_sweep_stamp()`, `commerce/shipment-labels.md`).
- Request Pickup booked labels whose parcel was scanned, on its way or delivered (a label stays active): the groups now leave them out (`commerce/shipment-label-pickup.md`).
- Create Labels on the orders list bought a label for addresses that had a tracking number already (by hand, CSV, import): now refused and reported, as the automatic label and Pack screen pass them over (`commerce/shipment-label-bulk-create.md`).

## What was read clean?
- File name and path checks, the lock and busy refusal, the unclear failed row, the return plan and its lock, customer refusal order, headers and the SVG page's CSP, expiry, cancel's prune, bulk run cap, print selection, PDF note, ZPL join, pickup window and failure text. Tracking numbers are at most 40 characters (`pg_label_answer()`), so the row's cut never splits from the parcel's number.

## What was left?
- `pg_shipment_label_remove_files()` marks a row removed even when `unlink()` failed; not marking would let stuck rows fill every sweep batch. Left as is.
- Two Cancel presses at once both call the service; the second shows the service's refusal. No lock added.
- The order screen (`view_order.php`) still draws Request Pickup for an address whose labels' parcels were all handed over; the request then says no label can be collected. Outside the hunt's file.
- `pg_shipment_label_open()` reports success when the row's INSERT fails (a reference the driver gave twice); not met in practice.
