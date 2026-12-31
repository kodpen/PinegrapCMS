---
name: erp-parasut-legacy-shipment-unsure
description: View Order › E-Shipment whose POST shipment_documents got no answer: the unsure mark on orders.parasut_shipment_id, the search before the next write, and every reader of the mark (#16005)
module: parasut
---

## What went wrong? (#16005)
- E-Shipment (`_parasut_create_shipment_claimed()`) wrote nothing on the order when `POST shipment_documents` got no answer (timeout, dropped connection) or a 5xx, though Paraşüt may have written the document. The next press wrote a second outgoing document: a second waybill and the stock counted out twice at Paraşüt. `shipment_documents` has no idempotency key; the press lock covers only two presses at once.

## What does E-Shipment keep now?
- Right before the POST the order gets the bare mark `?` (`ERP_EDOC_PARASUT_UNSURE`, the one Create Invoice uses). `parasut_order_shipment_id_after_create()`: the id, `''` after a 4xx (also the 404 naming a kept id, which is then sent once more), the mark kept after no answer, a 5xx or a 2xx naming no record (`erp_edoc_parasut_answer_unsure()`).
- The screen then says "Paraşüt did not say whether it took the shipment document (…). The next press of E-Shipment looks for it at Paraşüt first, so it is not written twice."
- `parasut_order_shipment_unsure()` reads the mark; the body is built by `parasut_order_shipment_body()` (description `lang('Order')` #number in the presser's language, the order's day, the buyer card).

## What does the next press do?
- The mark is never read as a record (no `GET shipment_documents/?`). After the buyer card and before the warehouse, product cards, stock seeds or the document: `parasut_order_shipment_find()` — `GET shipment_documents?filter[contact_id]&filter[issue_date]&sort=-id`, 25 a page, up to 20 pages; every item matched again (`parasut_order_shipment_matches()`: outgoing, same description and day, same contact when listed).
- One found: its id kept on the order, success, and the notice "…Paraşüt had written this order's shipment document (ID: …). The order keeps it now…". None: the document is written (marked again first). Several: refused naming the ids, delete all but one there. A page not answered, or pages left unread with nothing matched: refused, mark kept.
- The VKN/TCKN is asked on the order screen for the mark too (as for an empty column).
- UNVERIFIED: the two list filters were not seen live on `shipment_documents` (they are the sales invoice search's). A filter Paraşüt ignores only widens the pages read; one it refuses leaves the search failing and the mark on the order until it is looked at.

## Who else reads the mark?
- Create Invoice: refused before the token, nothing written (`parasut_order_shipment_unsure_refusal()`): press E-Shipment again first.
- ERP send (`erp_edoc_parasut_send_invoice()`): refused right after the legacy invoice check, before the buyer card (`erp_edoc_parasut_legacy_shipment_refusal()`), naming the way out: Provider Off, E-Shipment on the order screen, provider back on, send again. `erp_edoc_parasut_order_shipment_ids()` names no document for the mark.
- View Order: `parasut_order_shipment_status_badge()` — the button and the status row show "Check Paraşüt" (warning), never "Sent" or the mark as an id; the button stays offered with its own confirm text.
- The order list shows no shipment state.

## Tests
- `tests/parasut_shipment_unsure_test.php`: mark, answer reading, body, match, search, badge, both refusals, the order of mark, POST and search in the press.
