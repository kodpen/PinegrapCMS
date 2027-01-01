---
name: workspace-flows-review-due-start
description: "Flow starts for a due review (order.review_due) and an ordered product (order.product_ordered): where each is announced, once a record, the review fields and links, when no mail is due"
module: order_flow_starts, reviews, events
---

## Where is each announced? (#23831)
- `order.review_due`: in `pg_review_request_start()`, beside the campaign profile's call, under the same conditions and lock. `order.product_ordered`: in `pg_order_complete_line_campaigns()`, at the product's first line. The payloads are built in `includes/fn/order_flow_starts.php`.
- For flows alone, read and kept only while a live flow starts on it (`pg_order_flow_start_waits()`), with the Workspace on or off: [[workspace-flows-mail-starts]]. No profile has to be on.
- An order placed to send goods again or to exchange them announces no product, as it starts no profile.

## How often does one order start a flow?
- Review: once. `_key` is the order, so a second parcel starts nothing. A renewal goes under the order its subscription began with (`pg_order_review_due_key()`), as the profile asks once a subscription.
- An order a profile's request was already made for is not announced again. With a profile and a flow both on, each writes once.
- Product: once for each product of the order (`<order>:<product>`). `quantity` is the units of all its active lines, so the first line's start says the whole. A Condition on "Product" picks the product.
- The key stays used: after a shipment put right or a parcel that came back, the next shipment starts no second run of the flow.

## Which fields does the review e-mail have?
- `review_url` and `review_links`, by the profile's own functions, from the order as the box runs, in the language the customer ordered in (`includes/workspace/flow_mail_fields_review.php`). `order_number` is the event's own value.
- Only for the record's person. A typed address or a group gets the mail with both empty. They are never in the subject, the run or the event (`link`).
- A copy (BCC) keeps them: they open the public product page, nothing of the customer's.
- `order.product_ordered` has no fields of its own; its start values say it.
- Both mails, their page and their footer are in the language the customer ordered in (#23958); the words typed in the box stay as typed.

## When does no review e-mail go to the customer?
- Asked when the box runs, so also after a Wait: `ws_flow_mail_review_refusal()`, then the links. Nothing left to review; reviews or the product page gone; the order cancelled or no longer counted as bought; everything refunded or every parcel back; no longer shipped; the customer's account disabled (`pg_email_campaign_account_disabled()`).
- "No longer shipped" needs no numbered parcel as well: a shop that does not follow its parcels never hears that the carrier has them.
- The box settles done with `sent` 0 and the reason, the run goes on.
- A product's follow-up is not sent once its order is cancelled (e-mail, SMS and WhatsApp boxes), as a campaign profile's is withdrawn (#23958).

## Who is written to?
- The order's billing address. The event names no person, so a contact number given again to somebody else does not move the mail ([[core/contact-holders]]).

## And an order paid after it was shipped?
- `pg_order_state_review_on_payment()` asks once the customer was told of the shipment, read from the Order Shipped e-mail. A shop with no such profile on has no such record: its flows alone are asked (`pg_order_review_due_for_flows_alone()`), also when staff chose not to tell the customer.

Tests: `tests/order_flow_starts_test.php`, `tests/workspace_flow_mail_review_test.php`, `tests/review_request_left_out_test.php`.
