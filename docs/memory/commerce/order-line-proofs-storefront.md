---
name: order-line-proofs-storefront
description: Proofs of a buyer's own order over the storefront API: items[].proof of the order's answer, the file's bytes, approving or asking for changes, whose orders, the refusals, the cost
module: order_proofs_buyer
---

## Which routes does a shop front of its own call?
- `includes/api/resources/storefront_proofs.php`, all for the shopper of the customer token alone, none an MCP tool.
- `GET /storefront/customer/orders/{number}`: each line has `proof`, null when none is asked; else `state`, `state_label`, `waits` and `versions`, newest first.
- `GET …/orders/{number}/proofs/{id}/file` (`storefront.customer.proofs.file`): the bytes, always a download. `file.url` of a version is this address; it needs the application's credentials and the customer token.
- `POST …/orders/{number}/proofs/{id}/answer` (`storefront.customer.proofs.answer`): `answer` (`approved`, `changes`), `name`, `note`; can be rehearsed.

## Whose proofs are they?
- The order comes from `api_storefront_order_row()`, as for returns: somebody else's order and a number nobody has are the same 404. A version of another order is 404 too.
- Who may not open the version's file (`pg_file_refused()` for the shopper) neither reads nor answers it.
- A guest's order is in no account's list, so it has no road here, as with returns: the guest answers by the mail's link.
- While the shop is switched off every storefront route answers 503.

## How is an answer taken?
- By the page's functions: `pg_order_proof_buyer_check()` says whether it would be taken and writes nothing (the rehearsal stops after it), `pg_order_proof_buyer_answer()` writes, mails the shop and rings its bell, the model announces the event. The same answer again is 200, mailed once (six at the same moment too).
- 409 `proof_changed`, `proof_answered`, `proof_answered_often`, `order_cancelled`, `order_line_given_back`, `order_booking_over` as in [[order-line-proofs-api]]; 409 `proof_file_gone`; 422 on `name` or `note`.
- Ten answers an hour a line is the model's limit; beside it only the application's own rate limit counts. The ten return actions an hour are not used up by a proof.

## What does the answer leave out?
- The name of the member of staff who approved for the buyer: `answered_by` is `staff`, `answer_name` empty, their words stay in `answer_note` as on the page. `pg_order_proof_buyer_rows()` already gives no such name.
- The order's answer does not look whether the bytes are still there, since a stored file would cost a query and a download a line. The file route and the answer do.

## What does it cost?
- Measured (2026-12-26, sandbox): the order's answer 53 queries with 1 line and with 50 lines of two versions each, 85 and 89 ms, 2 and 61 KB; the file 44, a rehearsed answer 51, whatever the lines.

Tests: `tests/api_storefront_proofs_test.php` (stories in `tests/helpers/order_proofs_buyer_run.php`).

Related: docs/memory/commerce/order-line-proofs-api.md, docs/memory/commerce/order-line-proofs-buyer.md, docs/memory/api/api-storefront-customer-addresses-returns.md
