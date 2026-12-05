---
name: campaign-profile-flow-chain-stays
description: When the converter keeps a whole campaign profile chain as profiles: fields, page, limits, an off follower in a chain that is on (#13360), calendar reservations over 90 days ahead (#13361)
module: campaign_profile_flow
---

## When does a chain stay whole?
- Any profile of it with: no start for its action, a wait no box carries, a `^^field^^` (any name, read as `replace_variables()` does: a form field's hyphen or space too, #13359) that neither its event's start outputs nor the contact (name, first_name, last_name) fill (`pg_profile_flow_fields_missing()`; the page's text read from `pregion`), its page gone, a limit, or the graph over `WS_FLOW_MAX_NODES`. Its partners say "A profile of its chain stays: <name>."
- A head whose action never fires for the item it names (`pg_profile_flow_item_fires()`): a form, group or calendar action with item 0, any other with an item not 0 (left by an import or an old edit). It sends nothing today; its flow would have mailed every order or form (#13762).
- A follower of a gone profile, or followers in a ring, send nothing today: listed, never converted.
- A follower that is off while any profile of its chain is on: the chain stays, its reason "It is off while a profile of its chain is on; its flow would send it." A flow has no box that is off, so it sent the mail the owner had switched off (#13360). A chain all off still becomes a paused flow.
- A calendar "before the start" profile whose last 30 days' campaigns include one made more than `WS_FLOW_DELAY_MAX` before its send time stays: the Wait box refuses a date over 90 days away at run time, so that reservation's mail was lost (#13361). With no campaign in 30 days nothing judges it.
- Tests: `tests/campaign_profile_flow_test.php` (`test_campaign_profile_flow_off_follower`, `test_campaign_profile_flow_calendar_ahead`).
