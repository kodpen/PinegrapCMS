---
name: mistake-put-right-hunt
description: Bug hunt of mistakes taken back (2026-12-23): a wrong price sold, a campaign to the wrong people, bulk edits, an undone import, a paid or shipped mark on the wrong order
module: shipment_correction, sms_campaigns, email_campaign_create
---

## What was followed?
- A Monday on which staff take back the weekend's mistakes. On a sandbox: an order marked shipped and delivered, taken back and really shipped; Edit Campaign open on two screens; an SMS campaign stopped half way; the undo of an imported contact. The rest was read in the code and in the earlier hunts' files.

## What happens to the waiting e-mails when a shipment is taken back?
- An order that counted as shipped or delivered before a save and does not after it (`pg_shipment_correction_state()`) loses what still waits for its customer: delayed `order_shipped` and `order_delivered` e-mails, the review request, the satisfaction survey (`pg_shipment_correction_withdraw()`, called by `update_order()`). The Site Log says how many e-mails.
- Before, a customer whose parcel never left was asked for a review a week later, and told that the order had arrived.
- The withdrawn review request lets go of its order (`order_id` 0), so the real shipment asks again.
- Shipped and delivered e-mails now carry their `order_id`; one made before the update has none and is not withdrawn. While another address of the order still counts as shipped, nothing is withdrawn.

## What does an old Edit Campaign screen do to a stopped campaign?
- Nothing: the form posts `status_was`, and a status nobody touched keeps the stored one (`pg_email_campaign_kept_status()`), with a warning. Before, saving the subject put a campaign a colleague had cancelled back to be sent.

## How is an SMS campaign stopped half way?
- Edit SMS Campaign › Stop Sending, shown while messages wait (`pg_sms_campaign_stop()`): the campaign is cancelled, its waiting `sms_outbox` rows are deleted, and the result of what went out stays shown. Before, only an unsent campaign could be cancelled.

## What does an import's undo keep?
- A contact an ERP account is linked to, as every contact delete does (`pg_contact_delete_refusals()`). Before, the account pointed at a contact that was gone.

## What read clean?
- Edit Product opened before the price was put right does not write the wrong price back (`product-price-edit-was.md`).
- Cancel, void and restore of an order; Take Back Payment Received (its lasting effects are decided, `workflow/decisions-made-product-278.md`).
- An e-mail campaign cancelled half way shows how many got it; the send window and the job refuse it.

## What was left?
- Issues: #19128 (Workspace deletes a contact an ERP account is linked to), #19129 (delayed e-mails of a cancelled order), #19130 (no campaign to those who got an earlier one), #19131 (a restored order tells the customer nothing).
- Cancel Selected asks for no reason, so the cancellation e-mails of a wrong price say none; one order's Cancel Order does.
- A profile that became a flow is not withdrawn: the flow's own Wait box holds it.
- Deleting an SMS campaign that is being sent leaves its messages in the queue: stop it first.

Tests: `tests/shipment_taken_back_test.php`, `tests/email_campaign_status_kept_test.php`, `tests/sms_campaign_stop_test.php`, `tests/import_contact_undo_test.php`.
Related: docs/memory/commerce/order-changed-by-shop-hunt.md, docs/memory/commerce/product-review-request-email.md
