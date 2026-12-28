---
name: campaign-fields-not-filled
description: Which mail-merge fields (^^first_name^^) each kind of campaign fills, the one list, and the warning on the screens, in the API and on an assistant's card about the others
module: campaign_merge_fields
---

## Which fields does a campaign fill?
- `pg_campaign_merge_field_names($channel, $type, $action)` in `includes/fn/campaign_merge_fields.php` is the one list. By hand: `name`, `first_name`, `last_name`. Automatic: those, `action_date_and_time`, and by its action the three `calendar_event_*` dates or `order_reference_code`. SMS: none (`pg_sms_campaign_queue()` hands the text over as stored).
- `pg_campaign_merge_fields()` gives the values. The campaign job, Send Campaign, the web version and the warnings all go through the two, and `pg_campaign_present_send_fields()` is made of the list. A new field is added to both functions, nowhere else.
- The fields of a campaign profile's action (`^^review_url^^`, `^^tracking_url^^`) are filled when the campaign is made. An automatic campaign changed by hand gets only the list above, so its Edit Campaign is judged by that.

## What happened to any other field?
- `replace_variables()` leaves a field it does not know as written, on purpose: other callers fill in a second pass. Before (#21115) `^^key_code^^`, `^^frist_name^^`, one in the subject, in a link's address or in a `[[…||…]]` part (sent with its brackets) reached every recipient and no screen said so.

## What does the warning say, and where?
- Each field, where it stands (Subject, Text, Link, Picture, HTML), what is read there, and for a near miss "Did you mean ^^first_name^^?" (`pg_campaign_field_meant()`). A right field that is still not filled (bold inside it, a stray `^^` before it on the line, stored percent-encoded) says so.
- Edit Campaign and Edit SMS Campaign show it above the form while the campaign can still go. A save that sets it to go with a field the screen had not shown yet saves nothing, draws the form with what was typed and says to press the button again. The hidden `unfilled_shown` carries the marks of what was shown; a draft or paused save never asks.
- "Send now" on a held campaign (e-mail, SMS) posts the same marks: a field that screen has not shown, such as one written in another tab, releases nothing and opens the screen with the warning. Shown fields need no second press.
- Send Campaign sends its first batch while the window is drawn, so it shows the warning first, with "Send anyway" (`?unfilled_shown=`) and Close.
- New campaign stores the campaign paused and opens Edit Campaign, which shows it.
- API: `unfilled_fields` (`field`, `place`, `reads`, `suggestion`) in the single e-mail campaign, in every SMS campaign and in `detail` of the dry runs. It refuses nothing.
- An assistant's proposed campaign, or a change of its words or its release to ready, names them on its card while it waits ("Sent as they are written").
- The help beside the text names the fields that work, from the same list.

## What is not a field?
- `^^` as a smile: two of them with a sentence between them, spaces inside both, are passed over. One word between them (`^^ code ^^`) is named.
- What stands in an HTML comment, `<style>` or `<script>`: nobody reads it.

## What is not done?
- An SMS campaign that fills the names: a wish of its own. Its length and its price would differ for each recipient.
- The campaign profile screens name no unfilled field.

Tests: `tests/campaign_merge_fields_test.php`.

Related: docs/memory/ui/campaign-content-step.md, docs/memory/core/mail-encoded-merge-fields.md, docs/memory/core/campaign-waiting-present-text.md, docs/memory/platform/sms-campaigns.md
