---
name: shipment-label-asked-row
description: The shipment_labels row written before a carrier label service is asked (state asked): what fills it in, what takes it away, who may ask again while it stands, and which readers leave it out
module: shipment_labels
---

## Why is a row written before the service is asked?
- `pg_shipment_label_open()` called the service and inserted the row after its answer (#21055). A failed insert or a run cut in between left nothing, and the automatic run bought another label for the same address every tick.
- Now `pg_shipment_label_ask()` inserts the row first: state `asked`, reference `asked-<16 hex>` (the table allows a driver's reference once; no service gives one of this shape), no number, no file.
- The insert fails: the service is not asked. Code `not_recorded` (API 503 `service_unavailable`); the automatic run logs one line and ends.

## What happens to the row then?
- Made: filled in at once (`pg_shipment_label_fill()`), before the document is asked for or stored; the file's name is a second write.
- Refused: deleted. The automatic run then writes its own `failed` row, as before.
- No clear answer, or the process cut: it stands.
- Made, and the fill fails: it stands; the tracking number and the service's reference go to the Site Log, the server log and the answer (code `not_filled`, API 409 `label_unclear`). The automatic run ends there, so it does not pay for a label at every address it cannot record.

## Who may ask again while a row stands?
- `pg_shipment_label_create_check()` refuses with `asked_before` for everyone: the bulk run, the Pack screen, the API, a click. The automatic run passes over an address with any outbound row.
- A person who looked at the service goes on: Create Label and Create Return Label on the order ask "Create the label anyway?" (`confirm_unclear`, beside the two older questions of `pg_shipment_label_confirm_names()`); Create Return Label on the return says it in its own question; the API takes `confirm_unclear`.
- The yes turns the standing rows to `failed` before the create, under the address's lock (`pg_shipment_label_asked_looked()`; a request's label under its own, `pg_shipment_label_asked_settle()`): shown as history, no longer in the way. Rows `failed` with a person's id from before are the same.
- If the label is at the service, staff enter its number by hand (on a return: the return code).
- Outbound labels, return labels of the order screen and those of one return request each look at their own row (`pg_shipment_label_asked_where()`).

## Who reads the table and leaves it out?
- By `state = 'active'`: the create check, cash on delivery, bulk create, PDF and ZPL print, pickup, cancel, tracking (`shipment_tracking.php`), the delivery tower, the marketplace label, the customer's download, a return's label.
- By number or reference, which it has not: `carrier_webhook.php`, `shipping_import.php`.
- Changed for it: `pg_shipment_label_document()`, `pg_return_previous_approvals()`, `view_order.php`, `view_return.php`. The API lists it as state `asked`.
- The cost row (`pg_shipment_label_profit()`) is written only once the label is filled in.

## Does a marketplace's own label need it?
- No. `mp_label_keep()` inserts after the marketplace answered, but the label belongs to the package's cargo number: `mp_label_create()` reads it before it asks, so the next try gets the same label.

## Tests?
- `tests/label_row_before_carrier_test.php` (SQLite, `tests/helpers/label_row_before_carrier.php`).
