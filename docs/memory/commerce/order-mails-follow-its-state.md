---
name: order-mails-follow-its-state
description: A cancelled order's waiting automatic e-mails stop and start again on Restore Order with their own times; a restore tells the customer the order stands; an order paid at the door is asked for a review
module: order_state_mails
---

## What happens to an order's waiting automatic e-mails when it is cancelled? (#19129)
- `pg_order_state_mails_withdraw()` (`includes/fn/order_state_mails.php`), called by `process_order_cancellation_locked()` after the status write: every `ready` `order_completed`, `product_ordered`, `order_shipped` and `order_delivered` campaign of the order becomes `cancelled`. So it holds for every door: staff, the buyer, the API, the Workspace, the job, a marketplace.
- Before, "How do you like it?" with a delay of five days still reached a customer whose order was cancelled on the second.
- One that staff paused stays paused: it goes out only when somebody releases it.
- The review request, the survey, the abandoned cart and the gift card e-mail keep their own rules.

## How are they tied to the order?
- By `email_campaigns.order_id`. Order Shipped and Order Delivered carried it already; Order Completed and Product Ordered are now made with it (`pg_order_complete_campaigns()`, `pg_order_complete_line_campaigns()`). One made before the update has 0 and is not withdrawn.
- An e-mail that follows another one ("auto campaign sent") and a profile that became a flow carry no order and are not withdrawn.

## What does Restore Order do with them?
- `pg_order_state_mails_resume()` makes them `ready` again with their `start_time` unchanged: what fell due meanwhile goes out with the next run of the campaign job (an automatic campaign is never held as late, `platform/campaign-hold-late.md`). Several overdue ones go in one run, oldest due time first; a run sends 25 e-mails of the whole site.
- Which ones the cancel withdrew: `last_modified_timestamp` equals the order's `cancelled_at`; both are written from one clock read. One that staff cancelled or changed on another moment is not started again.
- A shipment or a delivery taken back while the order was cancelled: its e-mail stays cancelled.

## Does the customer hear of a restore? (#19131)
- Yes, "Your order #… stands" (with what is missing, `order-restored-mail-missing.md`), when the cancellation mailed them: the same conditions (the setting, not a marketplace order, an address, the site's sender), and no cancellation e-mail of that cancel that the queue keeps as failed or blocked (`pg_order_state_cancel_mail_refused()`). Nothing otherwise.
- In the language the customer ordered in (`pg_order_mail_lang()`), queued with the source `order:<id>`.
- A mail that could not go never stops the restore: the Site Log has a line and View Order shows a warning (`pg_order_state_restored_unsent()`). The Workspace's card says it too; the API leaves the Site Log line only.

## When is a buyer who pays at the door asked for a review? (#19400)
- When the payment is recorded: `pg_order_paid_steps()` calls `pg_order_state_review_on_payment()`, which starts the request (`pg_review_request_start()`, once per order) if the order still counts as shipped and has an `order_shipped` e-mail that went out or waits. At the shipment the order was unpaid, which is no purchase, and nothing asked again.
- A shipment saved without telling the customer has no such e-mail and stays without a request. So does a shop with no "Order Shipped" profile: the order, its address and its parcels keep no mark that the customer was told, and an order's SMS and WhatsApp rows are swept after 7 days.

## Does the shop's switch change any of it?
- No: what an order placed before the shop was switched off still sends goes on (`shop-off-automatic-messages.md`).

Tests: `tests/order_state_mails_test.php`.

Related: docs/memory/commerce/order-restore.md, docs/memory/commerce/order-cancellation-flow.md, docs/memory/commerce/product-review-request-email.md, docs/memory/commerce/mistake-put-right-hunt.md
