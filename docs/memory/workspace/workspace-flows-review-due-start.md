---
name: workspace-flows-review-due-start
description: "Flow starts for a due review (order.review_due) and an ordered product (order.product_ordered): where each is announced, once a record, the review fields and links, when no mail is due"
module: events, reviews
---

## Where is each announced?
- `order.review_due`: in `pg_review_request_start()`, beside the campaign profile's call. `order.product_ordered`: in `pg_order_complete_line_campaigns()`, once a line.
- For flows alone, kept only while a live flow starts on it: [[workspace-flows-mail-starts]].
