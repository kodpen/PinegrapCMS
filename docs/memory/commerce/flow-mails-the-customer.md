---
name: flow-mails-the-customer
description: When a live flow counts as mailing the customer of an event (pg_event_flow_mails()), a box whose page was deleted (#21133), who asks, what a run does with a binned page
module: order_ship_mark
---

## When does a live flow count as mailing the customer?
- `pg_event_flow_mails($event)` (`includes/fn/order_ship_mark.php`): the published graph starts on the event and at least one Send an e-mail box to the record's person, or to an address read from the run, can send: a text body, or a page body whose page is there. One such box is enough.
- `pg_event_flow_mail_pages($graph, $event)` (pure) names what the boxes send, 0 for a text. A flow with a text ends the search; else the pages of all the flows are read in one query. `pg_event_flow_mails_of($graph, $event, $there)` is the pure rule.

## When does it count only if it mails at every run?
- `pg_event_flow_mails($event, true)`, for a caller whose own mail stays away when a flow counts. `pg_event_flow_box_sure()` (pure): every arrow into the mail box comes from the start itself (a return arrow aside), the start has no filter, the flow no leave rule; the box goes to the record's person, not as marketing, with no sending hours. Any box in between can fail, and a failure skips what is behind it; a Wait can be stopped by hand. `{{…}}` addresses are not sure.
- The subscription screens ask it: a price change, a changed subscription, the card of a held renewal; so does the privacy request's line about a Delivery Date. A shipment and a booking ask whether a flow may mail.

## Who asks?
- The shipment card and "Mark Shipped Selected" (`order-mark-shipped.md`), the Workspace's ship change, `customer_notice` of the Site API (`api/api-order-shipment-notice.md`).
- `pg_booking_flow_mails()`: the line before and after a booking is moved, confirmed or cancelled, the Bookings settings, and whether the site is given its own profile of a booking action (`booking-mail-profiles.md`).
- `pg_subscription_told_by_mail()`: whether the customers are told of a price change or a changed subscription (at every run; `workspace/workspace-flows-subscription-change.md`).
- `pg_subscription_settle_flows()`: the card of a held renewal asks both, and is silent about a flow that only may mail (`subscriptions-held-card-mails.md`).
- `pg_privacy_gift_buyer_mail()`: whether a typed Delivery Date mails the buyer (at every run; `core/privacy-gift-recipients.md`).
- `pg_submitted_form_flow_mails()`: the card that completes a submission asks both, of one form alone: a third argument takes a flow's graph and gives the one to ask, null to leave the flow out (`workspace/workspace-change-form-complete-flows.md`). `pg_submitted_form_fee_flow_mails()` asks the same of the order written for the form's fee (`workspace/workspace-change-form-complete-fee-flow.md`).

## What does a run do with a page that is gone?
- Deleted: the box fails with "That page could not be found." and nobody is mailed.
- In the Recycle Bin: the box sends it as before (tried on a sandbox, 2026-12-25), so such a flow counts as mailing. Architect (2026-12-25): it stays so; only a page that is no longer there is gone, in the run and in the count at once, as no running site stops telling its customers of a shipment because of an update.

## Why?
- #21133: a starter's pages were removed, the shipping flow failed at every run, and neither the card nor the list said that the customer was told nothing.

## Who names the flow before its page goes?
- The question of Edit Page's Delete and of the Pages list's Delete Selected (`platform/page-delete-names-flows.md`), and the File Manager's "Where used" (`platform/file-manager-page-where-used-places.md`).

Tests: `tests/order_ship_mark_test.php`.
