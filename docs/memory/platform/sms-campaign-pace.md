---
name: sms-campaign-pace
description: How fast the SMS queue sends a large campaign (60 marketing a pass, #15138), the "how many will make it" sentence, the Result without expired messages, the reasons of failed ones
module: sms_campaigns
---

## How many messages does one queue pass send?
- `pg_sms_queue_run($seconds)` (`includes/fn/sms.php`) is bounded by its time budget, not by a row count: `job.php` runs `(15, $sms_marketing)` every tick (marketing lane off while maintenance mode holds, `maintenance-mode-jobs-wait.md`), Run now in Communication › Sends `(20)`.
- `pg_sms_queue_pass_lanes()` (pure) gives both lanes, service first (only the service lane when its `$marketing` is false), until 60 marketing messages (`pg_sms_queue_marketing_per_pass()`) reached the provider, then only the service lane, and none once the seconds are spent. An expired row costs no provider call and does not count.
- With the general job every minute (`pg_cron_jobs()` interval 60) that is 21,600 campaign numbers inside the 6-hour expiry.
- A message the provider's rate limit stops keeps the usual retry rule (`sms-outbox-queue.md`).
- Before #15138 a pass took ten rows: 3,600 numbers in six hours, the rest of a campaign expired unsent.

## Why not a longer expiry?
- Architect (2026-12-12, #15138): the 6-hour expiry (`pg_sms_campaign_expiry()`) stays; the fix is a faster send. No table, column or setting.

## What does the campaign screen say before sending?
- `edit_sms_campaign.php` (editable campaign, an included group chosen) counts the audience of the groups on the screen with `pg_sms_campaign_audience_of_groups()`; when `pg_sms_campaign_reach()` (pure: per pass × passes in the expiry, first pass in the queueing run) is below it, a warning in the SMS Message Delivery card says: "Of the N numbers of the selected contact groups, about M can be sent before the messages expire after 6 hours."
- An estimate: service messages and a slow provider take from the same passes.

## How does the Result count expired messages?
- `pg_sms_campaign_outbox_counts()` returns an `expired` bucket: a queued row past `expires_at`, or a failed row with no provider (the run records none for an expired one).
- `pg_sms_campaign_result_counts()` (pure) subtracts it from `queued_count`; the line reads "N queued, R refused, E expired" (the E part only when there are some), and expired rows are neither waiting nor failed. Campaigns list and read-only campaign alike.
- A week after the campaign its sent messages have left the queue while failed ones stay a month: from then on `pg_sms_campaign_queue_words()` tells only the lasting counts and the failed ones, with no bar. Before #20563 it read "0 / 35".
- The Site API counts by the same rule (`pg_sms_campaign_outbox_state_sql()`).

## Does the campaign say why messages failed?
- Yes, under Result on the read-only campaign (#23301): `pg_sms_campaign_problems()` groups `sms_outbox.last_error` of the failed, the unknown and the messages waiting for another attempt; `pg_sms_campaign_problem_lines()` tells the five most frequent as "Reason (N message(s)): …", then "Other reasons: N message(s)". Role 1 and 2 get a link to SMS settings.
- Expired messages are left out (their own figure), refused ones too: the refusal at queueing keeps only a count, its reason is kept nowhere.
- The Campaigns list and the Site API give the figures alone.

## Tests?
- `tests/sms_campaign_reasons_test.php`: the reasons. `tests/sms_queue_pace_test.php`: the pass's lanes, the reach estimate, the result counts, the callers' budgets.

Related: docs/memory/platform/sms-campaigns.md, docs/memory/platform/sms-outbox-queue.md
