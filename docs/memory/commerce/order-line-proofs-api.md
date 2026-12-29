---
name: order-line-proofs-api
description: Proofs of order lines outside the panel: the Site API's routes and MCP tools, the reason that ships a waiting line, the order.proof.* events, a person's export and erasure, "Where is this used?"
---

## Which routes are there?
- `includes/api/resources/order_proofs.php`; each is an MCP tool but the file. Reads under `orders:read`, writes under `orders:write`, as returns and shipments.
- `GET /order-proofs` (`orders.proofs.waiting`): lines that wait across orders, newest first, filter `state`. `GET /orders/{id}/proofs`: an order's lines with every version, `order_item_id` narrows it. `GET /orders/{id}/proofs/{proof_id}` and `…/file` (the bytes, always a download).
- `POST /orders/{id}/proofs` (`orders.proofs.send`) and `…/{proof_id}/approve`. `GET /orders/{id}` gives each line `proof`: `state` and `waits`, null when none is asked.
- No route changes or removes a version.
- The buyer's own routes: [[order-line-proofs-storefront]].

## How is a version sent or approved?
- By the panel's own functions (`pg_order_proof_panel_send()`, `_approve()`) under the order's ship mark lock, as the application's owner; then `pg_order_proof_tell_buyer()`. The answer has `buyer_mailed`, `not_mailed` (`address`, `page`, `closed`, `failed`) and `not_mailed_text`.
- The file: a form part `file`, `content_base64` with `name`, or `file_id`. `file_id` needs `files:read` and takes only what `GET /files/{id}` gives (public, no attachment), and the owner must be able to open it: otherwise a key would read a private file through a proof's copy. Owners below Manager cannot hold `files:read`, so their keys upload.
- 409 `proof_changed`: another version was sent since (`version_was`, or of two senders at once); also the approval of a version that is not the newest. 409 `proof_answered`, `proof_answered_often`, `order_busy`, `order_cancelled`, `order_line_given_back` (refunded in full), `order_booking_over` (its booking is over), `order_incomplete`.
- The ids end in `send` and `approve`, never `create`: a tool ending so is marked as only adding, and a client would not ask its person.

## How is a waiting line shipped over the API?
- `proof_reason` of `POST /orders/{id}/shipment` and `…/shipments/label`, after a 409 `proof_not_approved`: "Ship it all the same" for that address and that call. The activity log keeps it under the owner's username. A blank reason is none.

## Which events are announced?
- `order.proof.sent`, `order.proof.approved`, `order.proof.changes_requested`, from `pg_order_proof_send()` and `pg_order_proof_answer()` alone (`pg_order_proof_announce()`), so each door announces once. A reminder and a replaced version are none.
- `id` (the order), `order_number`, `proof_id`, `order_item_id`, `version`, `state`, `answered_by` (buyer, staff, null). No name and no words, as a return's event. Webhooks under `orders:read`; flows start on all three.

## What happens to the personal data?
- Export: section `order_proofs`, with each file's name; the staff's names are left out.
- Erasure and the retention rules that reach the order's labels (`orders`, `amazon_orders`, `tiktok_shop_orders`): `note`, `answer_name`, `answer_note` are emptied and the files deleted; version, state and times stay (`pg_order_proof_files_delete()`, also used when an order is deleted).

## Where is a proof's file used?
- "Where is it used?" names the order, line and version, for who manages commerce.

## What does it cost?
- Measured (2026-12-25, 40,000 orders, 80,000 lines): 100 waiting lines 0.1 s and 4 queries of its own; an order with 50 lines 5; the number does not grow with the rows.

Tests: `tests/order_proofs_api_test.php`, `tests/order_proofs_test.php`.

Related: docs/memory/commerce/order-line-proofs-model.md, docs/memory/commerce/order-line-proofs-panel.md, docs/memory/commerce/order-line-proofs-storefront.md, docs/memory/api/api-returns.md
