---
name: flow-mails-the-customer
description: When a live flow counts as mailing the customer of an event (pg_event_flow_mails()), a box whose page was deleted (#21133), who asks, what a run does with a binned page
module: order_ship_mark
---

## When does a live flow count as mailing the customer?
- `pg_event_flow_mails($event)` (`includes/fn/order_ship_mark.php`): the published graph starts on the event and at least one Send an e-mail box to the record's person, or to an address read from the run, can send: a text body, or a page body whose page is there. One such box is enough.
- `pg_event_flow_mail_pages($graph, $event)` (pure) names what the boxes send, 0 for a text. A flow with a text ends the search; else the pages of all the flows are read in one query. `pg_event_flow_mails_of($graph, $event, $there)` is the pure rule.

## Who asks?
- The shipment card and "Mark Shipped Selected" (`order-mark-shipped.md`), the Workspace's ship change, `customer_notice` of the Site API (`api/api-order-shipment-notice.md`).
- `pg_booking_flow_mails()`: the line before and after a booking is moved, confirmed or cancelled, the Bookings settings, and whether the site is given its own profile of a booking action (`booking-mail-profiles.md`).

## What does a run do with a page that is gone?
- Deleted: the box fails with "That page could not be found." and nobody is mailed.
- In the Recycle Bin: the box sends it as before (tried on a sandbox, 2026-12-25), so such a flow counts as mailing. A check that calls it gone while the run still sends it would warn of a mail that arrives, and give the site a second booking e-mail.

## Why?
- #21133: a starter's pages were removed, the shipping flow failed at every run, and neither the card nor the list said that the customer was told nothing.

## Who names the flow before its page goes?
- The File Manager's "Where used" of the page lists it under Flows (`platform/file-manager-page-where-used-places.md`). No delete asks that list by itself.

Tests: `tests/order_ship_mark_test.php`.
