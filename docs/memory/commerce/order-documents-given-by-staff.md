---
name: order-documents-given-by-staff
description: Contract, pre-information and KVKK consent accepted by staff in a "Log in as User" session (#20751): order_documents.source and consent_log say panel, no IP; who the staff was
module: legal_documents, order_completion, payments
---

## Who accepted the documents of an order taken on the phone?
- Staff, and the copy says so: `order_documents.source` is `panel`, the IP and the browser are empty, and the `consent_log` rows of the same acceptance have source `panel`. An empty `source` is the buyer. Before, the copy read as the buyer's own acceptance with the staff member's IP and browser.
- Architect (2026-12-26): the acceptance is kept and says who gave it; `source VARCHAR(16) NOT NULL DEFAULT ''` (step 11.0.433), no second column, no user id in a text. No stored row is changed: an older one cannot be told apart.
- Whether a country's rules on telephone sales ask for more than this is not decided by it.

## Where is it decided?
- `pg_legal_acceptance_source()` asks `pg_consent_answer_origin()`: "Log in as User" or a ghost session, never a guess from an empty IP. `pg_legal_documents_store()` writes the row; a row without acceptance carries the source too, and every text looks at `accepted_at` first.
- Until the update has run (`pg_schema_has('order_documents', 'source')`) the documents are kept without the column: such an order reads as the buyer's there, without IP and browser, and its consent rows say `panel`.

## And when the payment comes back later?
- The order keeps the answer at the redirect: `orders.legal_acceptance` gets `"source":"panel"` with empty `ip` and `user_agent`. No key is the buyer. A payment service's message has no session and reads it from there (`pg_order_legal_acceptance_read()`).
- Every redirect writes the whole answer over the one before: staff send the order to pay and the buyer then ticks the boxes, or the reverse, the later one counts, never a mix. An order completed without a service does the same when the row holds the other's answer (`pg_order_legal_acceptance_in_language()`).
- The browser's own return is completed with the session it comes back with. A session that changed hands in between (staff signed in as themselves in another tab) is read as it is then.

## Who of the staff was it?
- The site log: "Order was completed (…) (done by carl, logged in as this user)" when the order is completed in the staff session (bank transfer, a card charged at once, the browser's return).
- A payment service's message completes with no session, and its line names nobody. So a staff session leaves "Order was sent to the payment page (reference code: …)" with the same ending when the browser leaves (`pg_order_sent_to_pay_log()`); the Reference Code stands on the order's screen. A second attempt writes a second line; a buyer's session none.

## Where is it said?
- The order screen's Legal Documents card (one sentence under the list), the kept copy and its print, the receipt's attachments (`pg_legal_document_acceptance_note()`), `GET /orders/{id}/documents` (`source`), the person's data export (the column and the JSON). An erasure empties `ip` and `user_agent` and leaves `source`.

Tests: `tests/order_documents_given_by_staff_test.php`, `tests/api_order_documents_test.php`.

Related: docs/memory/commerce/phone-order-hunt.md, docs/memory/commerce/order-legal-documents-writers.md, docs/memory/core/consent-log-writers.md
