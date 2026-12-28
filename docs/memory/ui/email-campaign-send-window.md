---
name: email-campaign-send-window
description: The Send E-mail Campaign pop-up draws once and sends its batches over fetch (?format=json) instead of a meta refresh; its bar is named, the count and finish announced
---

## How does the send window send the next batch?
- `send_email_campaign.php` draws the progress screen once and sends nothing while drawing. An inline script then fetches `send_email_campaign.php?id=…&format=json&token=…` one second after each answer.
- Each JSON request sends at most 10 recipients, and starts none after a third of `max_execution_time` (5 to 20 s, `pg_email_campaign_batch_seconds()`). It answers `{sent, total, done, error, percent, percent_text, count}` (`sent` counts only accepted deliveries; the `done` answer adds `failed`, `all_sent`, `heading`, `message`, `core/email-campaign-send.md`); `percent_text` and `count` are formatted by the server (`lang('{var:1}%')`, `pg_format_number()`).
- The request gives the session back before it sends, so the panel's other tabs do not wait for the mail server.
- `done` is true on the request that finds no recipient left: that request runs the finish (status `complete`, activity log, auto campaigns), as the last reload did.
- Without script the old `<meta http-equiv="refresh" content="1">` still reloads the window: it sits inside `<noscript>`, with `batch=1` in its address.

## Why not the refresh?
- 5,000 recipients were 500 full reloads, one a second: a screen reader and the keyboard focus restarted each time (WCAG F41, 2.2.1 / 3.2.5).

## How does the JSON mode refuse?
- In JSON with a status (`core/json-endpoint-rules.md`): a bad or missing token 403 (compared with `hash_equals()` against `$_GET['token']`, not `validate_token_field()`), an unknown campaign 404, a cancelled campaign or a role-3 user who is not its creator 403 (`output_error_in_popup()` answers JSON in that mode). The script stops on any `error` or on an answer that is not JSON (the schema-update redirect, a PHP error) and shows the message in a `role=alert` box.
- An ended session, a deleted or a disabled account (`USER_LOGGED_IN` false) answers 401 before `validate_user()`; a user without the e-mail right (role 3 without `manage_emails`) 403 "Access denied." right after it, with the log line of `validate_email_access()` (#8507).
- The 401 says "Sign in again and send the campaign again", like the token 403, not the shared "Reload the page": a reload of this window replays its old `?token=` and ends on an HTML page.

## When does the window stop by itself?
- "Sending Stopped": the mail server took none of a request's e-mails (10 refused, or fewer once the time is up, `pg_email_campaign_server_refuses()`). The line names the reason and says to press Send Campaign later. Before #23086 it went on through all 3,000 and spent one attempt of each on the same outage.
- Recipients another window or the job holds: the window says so and asks again every 5 s instead of finishing without them.

## What does a screen reader hear?
- The bar (`role=progressbar`) is named by the "Sending Campaign Now…" heading (`aria-labelledby`); its percent is a span beside the bar, not inside it (Bootstrap 6 `.progress-bar` clips with `overflow:hidden; white-space:nowrap`).
- A visually hidden `role=status` line gets "x of y" once per tenth of the campaign, and "Campaign Sent. …" at the end. On done the finished block replaces the progress, Close (reloads the opener) replaces Stop & Close and takes focus; the header X reloads the opener too.

## What do Close and Stop & Close do without an opener?
- Every close button calls `pgSendClose(reload)` (`send_email_campaign_close_script()`): with a live `window.opener` it reloads the opener (Close only) and closes; opened as a tab (middle-click, a pop-up blocker) it goes to `edit_email_campaign.php?id=…` (My Campaigns from a refusal).

Related: docs/memory/ui/print-views-light-paper.md, docs/memory/core/json-endpoint-rules.md
