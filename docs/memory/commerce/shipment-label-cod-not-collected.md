---
name: shipment-label-cod-not-collected
description: A cash-on-delivery order's label with a service that does not collect: refused cod_not_collected until a person confirms on the order screen or the API, then made and said so (#17119)
module: shipment_labels
---

## When is a label refused with cod_not_collected?
- `pg_shipment_label_create_check()`, after every other refusal: `pg_shipment_label_collect_for()` above 0 (a COD order's first outbound label, `cash-on-delivery.md`), the driver does not collect and no confirmation was given. The rule is the pure `pg_shipment_label_collect_refusal()`; the sentence names the service and the amount.
- A return label and an order's second outbound label (collect 0) are never asked.
- Owner's decision (poll 331) and the architect's frame: `workflow/decisions-made-product-268.md`.

## Which driver collects?
- The one whose `info()` declares `collects => true`; `pg_label_info_normalize()` keeps only a boolean `true`, anything else is false. No list of names in core; a registered driver uses the same key. Today only Geliver (`carrier-label-geliver-cod.md`).
- A driver that does not collect is handed `collect` 0 on a confirmed label.

## Who can confirm?
- Only a person: the order screen's Create Label (the carrier chooser's pick too: the server decides for the chosen driver) and the Site API / MCP `POST /orders/{id}/shipments/label` with `confirm_no_collection` true.
- Order screen: `shipment_label.php` turns the refusal into a warning and keeps the request (`pg_shipment_label_confirm_keep()`, session); `view_order.php` takes it once (`pg_shipment_label_confirm_take()`) and asks in the panel's confirm dialog ("Create the label anyway?", `pg_shipment_label_confirm_markup()`); Create Label resends the same request with `confirm_no_collection=1` and `label_driver`.
- API: without it 409 `cod_not_collected`, in a dry run too (`api_order_label_refusal()`).
- Bulk Create Labels, the Pack screen and the automatic run never confirm: the address is passed with the sentence and no request reaches the service.

## What does a confirmed label leave behind?
- The result line adds "Issued without collection: {amount} will not be collected on delivery."; the Activity Log gets a line naming the label, the order and the amount (its user is who confirmed). Nothing is written on the order or the label row.

## What is not covered?
- Geliver unchanged: no collecting offer or a currency other than lira still refuses, with no confirmation path.
- Real collection on Aras Kargo (`IsCod` and the amount) is separate work; the driver then declares `collects`.
- Tests: `tests/shipment_label_cod_confirm_test.php`.

Related: docs/memory/commerce/cash-on-delivery.md, docs/memory/commerce/shipment-label-api.md, docs/memory/commerce/carrier-label-drivers.md
