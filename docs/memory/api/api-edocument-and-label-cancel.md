---
name: api-edocument-and-label-cancel
description: An invoice sent to the e-document provider, its state read, and a shipping label cancelled over the Site API and MCP (#21830): the codes, an unclear answer
module: shipment_labels
---

## Which routes do what the panel's buttons do?
- `POST /erp/invoices/{id}/edocument` (`erp.invoices.edocument.send`, `erp:write`): `erp_edoc_invoice_send()`, the invoice screen's Send. `hand_over` true is Hand to GİB (`erp_edoc_invoice_submit()`) for a draft the provider holds; without it a repeated call answers 409 `edocument_held`, so it never makes a draft official.
- `GET …/edocument` (`erp:read`): the stored state, `can_send` with the refusal, `can_hand_over`, `can_refresh`; no call to the provider. `POST …/edocument/refresh` (`erp:write`): `erp_edoc_invoice_poll()`.
- `POST /orders/{id}/shipments/labels/{label_id}/cancel` (`orders.labels.cancel`, `orders:write`, `moves_money`, so closed to an OAuth connection over MCP): `pg_shipment_label_cancel()`, the label's Cancel. The label must belong to the order in the path.
- Each write has a dry run that makes every check and asks nobody. The site log gets the screen's line and one naming the application.

## Which codes does a refusal carry?
- E-document, 409: `edocument_not_sendable`, `edocument_already_sent`, `edocument_held`, `edocument_incomplete`, `edocument_date_refused`, `edocument_refused`, `edocument_not_handed_over` (the draft stands there, `hand_over` sends it), `edocument_not_sent`, `edocument_unclear`. An unanswered refresh is 503 `service_unavailable`.
- Label, 409: `label_busy` (another create or cancel of the address runs), `label_cancelled`, `no_label_service`, `label_refused`, `label_unclear` (also a row in state `asked`). `pg_shipment_label_cancel_check()` holds the checks for the screen and the API.

## What is said when the provider or carrier gives no clear answer?
- The driver marks its answer `unclear` (no answer, a 5xx, a success that names no record), the service hands the mark on, the route answers `edocument_unclear` or `label_unclear`. It never says the work was done.
- The next send is refused with `edocument_unclear` until a person has looked: `confirm_unclear` true. It is known by a stalled `sending` row (`erp_edoc_invoice_send_stalled()`) or by the driver's `send_lost`.
- Limits: İşbaşı's `erp_edoc_isbasi_send_lost()` reads the last create in `erp_edoc_log`, kept 30 days, and only the active provider is asked. The invoice screen itself does not ask for a confirmation after a lost send.

## Where is the code, and what does a call load?
- `includes/erp/api_edocument.php` and `includes/api/resources/order_label_cancel.php`, each read only by its own routes. A module's route names its file in its row, `'file' => 'erp/api_edocument.php'` (under `includes/`), and `api_route_load()` requires it; a core route has its line in `api_route_files()` (`api-route-files-load.md`).

## How is it tested?
- `tests/edocument_api_test.php` runs the real service, driver and handlers over SQLite with İşbaşı stood in for (`tests/helpers/edoc_api_run.php`: lost, down, refused, no id, login); `tests/shipment_label_cancel_api_test.php` the label with a stand-in service.
- A sandbox needs `allow_http` in `erp_edoc_http()` for a stand-in on 127.0.0.1; `entry_url` of the İşbaşı credentials then names it.
