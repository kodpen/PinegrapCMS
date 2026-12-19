---
name: campaign-profile-flow-chain-stays
description: When the converter keeps a whole campaign profile chain as profiles: fields, page, limits, an off follower, far reservations, a send time before the action, a cut text, a refused publish
module: campaign_profile_flow
---

## When does a chain stay whole?
- Any profile of it with: no start for its action, a wait no box carries, a `^^field^^` (any name, read as `replace_variables()` does: a form field's hyphen or space too, #13359) that neither its event's start outputs nor the contact (name, first_name, last_name) fill (`pg_profile_flow_fields_missing()`; the page's text read from `pregion`), its page gone, a limit, or the graph over `WS_FLOW_MAX_NODES`. Its partners say "A profile of its chain stays: <name>."
- A head whose action never fires for the item it names (`pg_profile_flow_item_fires()`): a form, group or calendar action with item 0, any other with an item not 0 (left by an import or an old edit). It sends nothing today; its flow would have mailed every order or form (#13762).
- A follower of a gone profile, or followers in a ring, send nothing today: listed, never converted.
- A follower that is off while any profile of its chain is on: the chain stays, its reason "It is off while a profile of its chain is on; its flow would send it." A flow has no box that is off, so it sent the mail the owner had switched off (#13360). A chain all off still becomes a paused flow.
- A calendar "before the start" profile whose last 30 days' campaigns include one made more than `WS_FLOW_DELAY_MAX` before its send time stays: the Wait box refuses a date over 90 days away at run time, so that reservation's mail was lost (#13361). With no campaign in 30 days nothing judges it.
- A profile counted from its action, set "before" with a send time (a row from before the form forced "after"): its moment is that time on the action's day or the day before, always past, so it makes no campaign; a Wait box would move on to the time and mail every action (#16989).
- A subject over 250 characters or a plain text over 20,000: the e-mail box keeps no more and cut it without a word (`pg_profile_flow_email_cut()`, the box's own `ws_step_config_normalize()`; spaces and line ends it tidies are no cut) (#16989).
- What the publish refuses (`ws_flow_problems()` of the graph: a plain text profile without a subject or text, a From, Reply-to or BCC that is no address): the reason is the flow's own sentence naming the box. Before #16989 the report said "becomes a flow" and the switch failed it.
- Tests: `tests/campaign_profile_flow_test.php` (`test_campaign_profile_flow_off_follower`, `test_campaign_profile_flow_calendar_ahead`, `test_campaign_profile_flow_before_action_send_time`, `test_campaign_profile_flow_text_cut`, `test_campaign_profile_flow_publish_problems`).
