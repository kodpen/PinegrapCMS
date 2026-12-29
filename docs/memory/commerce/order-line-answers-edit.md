---
name: order-line-answers-edit
description: "Edit the answers" on View Order: staff correct a typing mistake in a line's product form (the engraved name) after the order, until that piece has left; what may be changed, by whom, the trail
module: order_line_answers
---

## Can a text the customer typed wrong be put right after the order?
- Architect (2026-12-23), of #19161: staff who may edit the order change the text answers of a line's product form on View Order until that piece has left. The old and the new text stand in the audit trail, the customer's order page shows the new one, no e-mail goes out.
- Built in #20384: "Edit the answers" under each "Form" box opens `edit_order_answers.php` (`order_id`, `item`, `piece`). Rules and write: `includes/fn/order_line_answers.php`.
- Before, no screen wrote a placed order's answers: "it should read Ayşe, not Ayse" stayed an order note, and the prints, the export and the API kept the wrong text.

## What may be changed?
- Every answer that has a stored row: text, choice, date, time, e-mail address, rich text, also of a field deleted since (as text). A file and a signature are shown, never changed. A question with no stored row is not offered.
- Checks are the cart's: a required answer is not emptied, the field's Maximum Characters, a valid date, a choice of the list; a stored choice no longer in the list may stay. Rich text is filtered as a visitor's.

## Until when?
- `pg_order_line_answers_refusal()` over `pg_units_to_send()` (`units-to-send.md`): a completed or exported order, a piece still to send. A counter sale was handed over, so it is closed.
- Nobody records which piece of a line went first: with one sent of three, piece 1 counts as gone. One form for the whole line stays open until its last unit has left.
- A line with no address (a ticket, a membership) stays open whatever the order's age; a line to an address with nothing recorded closes after 90 days.

## What when two people edit at once?
- The save runs under the order's ship mark lock. A form posts `_was` and `_opened` (`submitted_form_meanwhile.php`): a field nobody touched keeps the stored text, one both changed is a conflict that names the other text; saved again it replaces it. An answer that already reads as typed says "Nothing was changed."

## What does the audit trail hold?
- One `update` line of the order with the key `line_answers`: "SKU (2/3): question" => old and new. `pg_privacy_erase_audit_fields()` empties that key, so an erasure takes the texts out of the trail too.
- `orders.last_modified_timestamp` moves, so the API's `modified_since` finds the order.

## Can a program make the correction?
- Yes: `POST /orders/{id}/answers` and its MCP tool, under these rules and this write (docs/memory/api/api-line-answers-write.md). A rule is changed here, never there.
- `pg_order_line_answers_check()` is the save without its lock and its write: the API's dry run.

## What does not follow a correction?
- A form a product created or updated when the order was completed keeps its own copy. View Order says so after a save when the line made such records, and staff correct them in Submitted Forms (#23041). Before, the ticket and the door list showed the colleague who came instead, the attendee's record the first name, and nothing told it.
- A proof keeps the text it was made with. After a save in the panel, View Order says so for a proof the customer has or approved and asks staff for a new version (`pg_order_line_answers_notice()`, #22702); the proof's state is not changed, and the API's answer does not say it.
- The next orders of a running subscription; the save says it (docs/memory/commerce/subscriptions-answers.md, #23096).

Tests: `tests/order_line_answers_test.php`.

Related: docs/memory/commerce/personalised-goods-hunt.md, docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-screen-overview.md
