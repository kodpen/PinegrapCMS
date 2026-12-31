---
name: campaign-profile-seven-actions
description: The seven automatic e-mail profiles (left cart, due review, ordered product, ending credit or access, subscription price or change) as flows: start, days, what stays, the second conversion
module: campaign_profile_flow
---

## Which start does each of the seven become? (#23958)
- `order_abandoned` → `order.abandoned`, `order_review_request` → `order.review_due`, `credit_expiring` → `credit.expiring`, `subscription_price_changed` → `subscription.price_changed`, `subscription_updated` → `subscription.updated`.
- `product_ordered` → `order.product_ordered` and a Condition `{{trigger.product_id}}` eq the product (box `product`).
- `access_ending` → `access.ending`; its days are the start box's `days_before`: whole days, 1 to 90, in days or hours. A send time is a Wait box "0 days, then at"; before 01:00 none, as the first job run after midnight may come after it and the box would take the next day.

## Which fields count as filled?
- What the e-mail box builds for the event (`pg_profile_flow_family_names()`), so `subscription_renewed` and `credit_issued` convert too.

## What stays a profile, and says so in the report?
- A customer's link in the subject, or in the text with a BCC address: the box leaves it out of both. The starter's "Order Assistance" is one (BCC and `^^order_reference_code^^`). Review links go in a copy, so they do not count. An encoded `%5E%5E` field in a page's link is read too.
- An e-mail about an order whose words are translated into another language of the site (`pg_profile_flow_translated()`; read from the store, as a profile that is off has no uses), or whose page has a translation or site links: a flow writes its words in one language.
- `subscription_failed` and `subscription_cancelled` (`pg_profile_flow_moment_reason()`). Architect (2026-12-31, channel message 14012): a conversion loses no e-mail, so a profile that writes at a moment no flow start hears stays, by its action, whatever happened on the site. Tried with all five subscription profiles: at each moment the same one mail goes before and after the conversion.

## How is a site converted again?
- Step 11.0.469 calls `pg_profile_flow_switch_mark_learned()`: due once more where a profile of a learned action is left. A done state keeps `knows` (`PG_PROFILE_FLOW_KNOWS`, 2), so a second run marks nothing; a state due or running is left. Raise the number, add the actions to `pg_profile_flow_switch_learned()` and add a step when the converter learns more.
- The bell tells of the new flows alone (`before`), and is silent when there is none.

## Never both, never neither?
- Around the switch the person is read as the box reads it (`pg_profile_flow_event_account()`): an access, a card and a subscription go to the account. Tried with all of them inside the 60 s: one mail each.
- Access with a send time: the flow starts at midnight, so a switch between midnight and that time told nobody. The switch now tells the flow of the day under way (`pg_profile_flow_access_day_begun()`).

## Who owns the flow?
- For an event about a contact (credit, a subscription's change or price) the creator needs the right to contacts beside the shop's, else the first administrator: the box writes to nobody its owner may not read.

## Which differences are left?
- The footer of a commercial plain text has one empty line less; an HTML mail has no "View this email at our site".
- An access sold on the very day of the notice, before its send time, was told by the profile and starts no flow.

Tests: `tests/campaign_profile_flow_test.php`, `tests/campaign_profile_switch_mark_test.php`, `tests/access_ending_mails_test.php`. Related: [[campaign-profile-overview]], [[workspace/workspace-flows-mail-starts]].
