---
name: bug-hunt-areas-campaign-profile-flows
description: Bug hunt of e-mail campaign profiles switched to flows (campaign_profile_switch.php, campaign_profile_flow.php, PR #13762): three faults fixed, what read clean
module: campaign_profile_flow, campaign_profile_switch
---

## Which area did this hunt read?
- `includes/fn/campaign_profile_flow.php` (converter, dry run), `includes/fn/campaign_profile_switch.php` (tick, chain switch, event window, followers drain, notice, screens), their callers (`job.php`, `messages_automatic.php`, the profile screens, `order_ship_mark.php`) and `tests/campaign_profile_flow_test.php`, `tests/campaign_profile_switch_test.php`.

## What did it fix? (PR #13762)
- A profile whose action never fires for the item it names (an order, subscription, booking or credit action with `action_item_id` not 0, left by an import or an old edit; a form, group or calendar action with 0) sent nothing, yet became a live flow mailing every order or form. It stays now: "Its action never fires for the item it names, so it sends nothing today." (`pg_profile_flow_item_fires()`).
- The tick counted its 20 s from before the dry run; on a site whose plan took the whole budget (the job late, 1 s left) every tick stopped before its first chain and the conversion never moved. Now it always tries one chain (`pg_profile_flow_switch_goes_on()`).
- A tick cut between the flow's publish and the head's `UPDATE … enabled = 0` left the head on; the chain counted as switched, so no tick turned it off and the profile and the flow both mailed. The next tick turns such heads off (`pg_profile_flow_heads_left_on()`), with a Site Log line.

## What read clean?
- The Wait box against `create_auto_email_campaigns()` scheduling (after the action, calendar before or at the start, send time moved on), the ±60 s event window by address or contact (bookings find their contact by the booking's address), the follower drain's walk up the chain, the report reader by role, the screen door and left SQL, the publish refusal deleting its draft.
- Left alone: the drain runs only at minutes ending in 0, so a job that never runs then keeps followers on; harmless, as a switched head makes no more campaigns.
