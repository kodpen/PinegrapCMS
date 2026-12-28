---
name: decisions-made-product-387
description: Decisions made, product part 387 (2026-12-25, architect), rules only: an erasure whose section fails, what of an order stays after it, the order of "Erase and send", an opened inspection
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-386.md`.
- All of this part is the architect's and is written as rules only (`workflow/access-findings-off-github.md`).

## What does an erasure do when one of its sections fails?
- The sections that carry what the person is found by (contact, account, passkey; whatever the erasure's scope reads) run last, and only when every other section succeeded. A mark in the list entry orders them; a test holds that every entry on the scope's tables carries the mark.
- The other sections are independent. The request is not done and names the section, with no personal data; "Finish the erasure" runs what is left. The dry run calls the same sections. A retention rule's run follows the same.
- A test table makes each entry throw. A load test covers every family of files the erasure, the export and the general job load.
- A cut run loses nothing it had to say: the list "Where the name may still stand" and every marketing refusal are written whole, and a cut run leaves an audit line.

## What of an order stays after its buyer is erased?
- Emptied like `orders.notes`: the typed text of `orders.cancellation_reason` (a fixed choice and the unpaid-transfer sweep's own sentence stay), `orders.po_number`, `orders.vat_request_id`, `order_returns.decision_note`, `order_refunds.notes`, `ws_approval_guests.note`, and `order_items.add_watcher` where it is the erased person's own.
- `orders.vat_id` is never emptied: an empty value would turn a reverse-charge order into a plain exemption. It becomes a neutral, non-blank mark shown as "Erased"; one function answers every reader; the mark is never sent to VIES, copied, or given as a number by the API, which says `reverse_charge`. `vat_checked_at` stays. The dry run names those orders.
- The nightly retention rules of orders and carts take the typed reason and `po_number`; the tax number has an entry of its own that no retention rule runs. Not tried: a real run of the nightly retention.
- A former staff member: the Workspace profile (mail signature, meeting address) goes; own notes go unless shared or handed over, and the dry run names the count; a shared note stays with its writer's name replaced.
- The drift test of the lists names all these columns.

## In what order does "Erase and send" work? (holds the release)
- The erasure first; the mail only when the erasure is whole, and once.
- The request keeps the address until the mail has gone; its own row is erased last. Nothing else reads the kept address.
- A break leaves the request open, and pressing again finishes it. A refused mail reads "erased, the answer has not been sent" and only the mail is tried again; "finish without the answer" ends the kept address with an audit line.
- Sibling erasure requests close only when whole, with one mail. Reminders and the due day go on.

## Whom does an opened inspection of a private channel count for?
- Only the person whose session it is, never in a request's viewer. The sharer's role is asked anew with the rest.
- A cancelled request runs no further tool: the status is read before each tool call; a write that is running is not cut.

Related: docs/memory/core/personal-data-erasure.md, docs/memory/core/privacy-request-holds-erasure.md, docs/memory/commerce/eu-vat-checkout.md, docs/memory/workflow/access-findings-off-github.md
