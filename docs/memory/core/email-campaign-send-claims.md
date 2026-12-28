---
name: email-campaign-send-claims
description: Send now and the campaign job claim recipients with one conditional UPDATE, so overlapping runs never deliver twice; follow-ups only from the run that finished the campaign
module: email_campaign_send
---

## How do Send now and the job avoid sending one recipient twice?
- With the retry columns (`pg_email_retry_ready()`) both claim before sending: `pg_email_campaign_claim_query($ids, $token)` sets `claimed_at` and `claim_token` only where `complete = 0`, `claimed_at = 0` and the row is due. One statement is atomic even on MyISAM, so each row goes to one run; the token says which rows a run won (`pg_email_campaign_claim_token()`).
- Send now reads only `claimed_at = 0` rows, keeps the ones it won, passes its token to `pg_email_campaign_skip_suppressed()` and `pg_email_campaign_record_failure()`, clears the claim when it marks a row complete and releases the rest at the end of the batch.
- Before #7057: Send now ignored claims. A manager pressing Send Campaign while a job run held the same recipients sent each of them twice.
- Without the retry columns the old flows stay: the job holds one recipient at a time under a named lock (`GET_LOCK`), Send now is unclaimed. Under `LOCK TABLES`, as before, the first read of a table off its list (the settings `email()` reads, an automatic campaign's order, one table twice in a query) ended the run and no campaign went out (#20146).

## What frees a claim a run left behind?
- `pg_email_campaign_stale_claim_query($campaign_id)` after 15 minutes. The job frees every campaign; Send now frees its own campaign first, so a claim of a closed or crashed window does not hold a recipient forever while the job is off.
- Before each message a run asks `pg_email_campaign_claim_renew($id, $token)`: still its own and the campaign still `ready`; the fifteen minutes then count from that message. Before #20563 a run over fifteen minutes (slow mail server, many e-mails a run) sent recipients the next run had taken too, and a pause or cancel stopped only the run after it.
- While another run holds rows the send window waits and asks again (`ui/email-campaign-send-window.md`); it finishes once none is held.
- A run stops in time and releases the rows it did not reach (`core/email-campaign-send.md`), so a cut request is the exception, not the rule. A message the server took right before a cut is sent again after the 15 minutes.
- An unclaimed row whose `claim_token` starts with `pick` waits for the pick at the send and cannot be claimed (`core/email-campaign-pick-at-send.md`).

## Who queues the follow-ups of an automatic campaign?
- Only the run whose `UPDATE email_campaigns SET status = 'complete'` changed the row (`mysqli_affected_rows() === 1`), in both paths, as with the `campaign.sent` announcement, which comes last: a listener that runs out of memory takes neither the log line nor the follow-ups with it (#23086). Before #7057, a job run that found the campaign already finished by another run still called `create_auto_email_campaigns()`, queuing the follow-up campaigns twice.
- Tests: `tests/email_campaign_send_test.php`, `tests/email_campaign_job_old_flow_lock_test.php`.

Related: docs/memory/core/email-campaign-send.md
