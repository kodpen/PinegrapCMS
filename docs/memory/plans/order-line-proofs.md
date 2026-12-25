---
name: order-line-proofs
description: Plan (owner 2026-12-25, polls 493 and 497): a proof per order line with versions, approval by a signed link, an order that waits, a reminder; steps PF1-PF5
---
## What is built, and why?
- A shop that makes to order (print, engraving, signs, cakes, tailoring) shows the buyer a proof before it makes the piece. Before, this ran through a form record with comments: View Order did not name it, "approved" was plain text, nothing held the order, nobody was reminded.
- Owner (2026-12-25, poll 493): a proof flow per order line. Poll 497: its own table and a mark on the product.
- The rules every step keeps: `plans/order-line-proofs-rules.md`. Priority 6. The link between an order and the form record it made (`forms.made_by_order_item_id`, poll 494) is a task of its own and stays beside this.

## Which steps?
- **PF1** The schema step (its turn on the migration file is marked in the agent channel) and the model in `includes/fn/order_proofs.php`: versions, states and moves, the waiting state of a line and of an order, the signed link; pure parts tested. Edit Product gets the switch "Needs a proof before it is made"; the products file and the API their field.
- **PF2** The panel: the block "Proof" at each line of View Order, "Send a proof", "Approve for the buyer", the badge and the filter "Waiting for proof approval" on the orders list, what shipping does with a line that waits, the bell.
- **PF3** The buyer: the page `proof.php` (URL-called, built as `track_shipment.php` is), the same block in the order view widget and the classic order view, the mails (proof sent, reminder, the answer to staff), the reminder in the general job, the two settings.
- **PF4** The API resource and the MCP tools (list, read, send a version, approve for the buyer), the webhook and flow events, a contact's export and erasure.
- **PF5** Close-out by the architect: the lasting lines to `commerce/`, this plan deleted.
- Each step waits for the one before it; PF2 and PF3 may run side by side after PF1, as they share no file.

## How is each screen put together?
- The block "Proof" on View Order sits under its line, folded while the line has no proof and its product no mark. Open: one row a version, newest first (number, the file as a link, the staff's note, sent on, state, who answered when, the buyer's words), then the buttons "Send a proof" (a file from the computer or from Files, a note) and "Approve for the buyer" (a note is asked). Drawn as the returns card on the same screen.
- `proof.php`: the shop's name as a link home, the heading "Your proof", the order number and the line's name, the proof shown (a picture as a picture, a PDF in the browser's viewer, anything else as a download), the staff's note, a box for the name, two buttons: "Approve" and "Ask for changes" (which asks for words). Once answered the page is read-only and lists the earlier versions under it.
- Site Settings › Commerce gets the card "Proofs": the days before a reminder (3) and how many reminders (2), drawn as the other Commerce cards.

## What is not in it?
- Drawing on the proof or pinning a comment to a place of it; the answer is words.
- A proof before the order is paid, and a price that changes with the answer.
