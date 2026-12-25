---
name: email-campaign-job-off-words
description: With the campaign job off (E-mail sending, "Enable Email Campaign Job") a campaign goes out only when "Send Campaign" is pressed on Edit Campaign: which screens, API answers and assistant words say so
module: email_campaign_words
---

## Will a campaign go out by itself?
- `email_campaign_job_enabled()` is the one answer. The texts are in `includes/fn/email_campaign_words.php`; each takes that answer as an argument and never asks the setting itself.
- Job on: a ready campaign ("Scheduled") goes out at its send time or, without one, with the next run of the scheduled task.
- Job off: a ready campaign ("Ready to Send") waits for "Send Campaign" on Edit Campaign. A send time stored earlier is ignored, and automatic campaigns (campaign profiles) wait the same way.

## What did it fix?
- #19383: the notice after New Campaign said the campaign goes out once Status is Ready to Send and saved; after the save the list said only "The campaign has been saved." and nothing went out. With the job on, the same notice named a status the form calls "Scheduled".

## Where is it said?
- Edit Campaign: the notice after New Campaign, a help line under Status, the notice after the save (job off: with a link back to the campaign; a save opened from another screen, the dashboard for one, then returns to the campaigns list, the only place that notice shows).
- New Campaign: the send time's help line names "Scheduled"; the card is drawn only while the job is on.
- Sends list, job off: a ready e-mail campaign, an automatic one too, has the state `ready` ("Ready to Send") in place of Scheduled, Sending or Queued. The state is offered only then, and the Queued tile leaves those recipients out.
- Sends calendar: `Waits for "Send Campaign"` as a hand mark on the entry and in the legend.
- Campaign profiles (list, New, Edit): a note above the screen; the link to E-mail sending is for role 2 and above.
- Site API: `sends_by_itself` (boolean) on Campaign. Pinegrap AI reads it too (`ws_record_site_campaign_line()`).

## What does not depend on this setting?
- SMS campaigns: the general job queues them (`pg_sms_campaigns_run_due()`), so their words stay.

## What is left?
- The dashboard's greeting still says "A campaign is scheduled to go out …" while the job is off (`includes/dashboard/brief.php`, held by #19530 at the time).

Tests: `tests/email_campaign_job_off_words_test.php`.

Related: docs/memory/ui/email-campaign-create-refusals.md, docs/memory/core/email-campaign-send.md, docs/memory/platform/messages-area-sends.md
