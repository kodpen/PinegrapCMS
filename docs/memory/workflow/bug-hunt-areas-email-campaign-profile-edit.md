---
name: bug-hunt-areas-email-campaign-profile-edit
description: Bug hunt of Edit Campaign Profile and Duplicate (edit_, duplicate_, add_email_campaign_profile.php and their shared form, 2026-12-10): four faults fixed, what read clean
---

## Which area did this hunt read?
- `edit_email_campaign_profile.php`, `duplicate_email_campaign_profile.php`, `add_email_campaign_profile.php`, their shared form `includes/forms/email_campaign_profile_form.php` (cards, validate, columns) and the save and delete in `includes/fn/email_campaign_profiles.php`. The import, the switch to flows and the converter had their own hunts (`bug-hunt-areas-campaign-profiles-import.md`, `bug-hunt-areas-campaign-profile-flows.md`).

## What did it fix?
- Joined a Contact Group: the Contact Group picker printed group names raw (liveform prints a select label as it is), so "Kids <5 & teens" broke its option and markup in a name reached the page. `pg_email_campaign_profile_group_label()` escapes it.
- A user without commerce access could save Store Credit Issued or Store Credit Expiring by posting it: the form checked only the order, product and subscription actions, while the import and the API refused credit too. Both now use `pg_email_campaign_profile_action_needs_commerce()`.
- Calendar Event Reserved: a profile whose event later had its reservations turned off opened with the Calendar Event picker on its placeholder (`get_calendar_event_options()` lists only events taking reservations), and Save of any change asked for an event. The stored event is kept in the picker, marked "(reservations off)" (`pg_email_campaign_profile_calendar_options()`), when the user may see it.
- Auto Campaign Sent: the "Campaign Profile for Campaign that was sent" picker offered profiles a flow was made of, which the save always refuses. They are left out with the ring (`pg_email_campaign_profile_follow_picker_left_out()`).
- Tests: `tests/email_campaign_profile_edit_hunt_test.php`.

## What read clean?
- Duplicate: the not-found and role-3 owner checks, the token, the copy stored disabled (`decisions-made-product-28.md`), the unique name within 100 characters (`pg_bracket_suffix_name()`), the insert (`db()` stops on a failed query, so no false "duplicated" log).
- Edit: the converted-profile door, the prefill and its gone notices, the delete confirmation, the error redirect, the shared save's `or output_error()`; an unticked Enabled saves 0 under the pinned non-strict `sql_mode`.

## What was left?
- The form does not check enabled, format, schedule unit and purpose against their lists as the import does; only a hand-made POST reaches it, and such a user can pick every listed value anyway.
