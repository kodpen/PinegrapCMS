---
name: notification-channels-hunt
description: The second bug hunt of the Slack, Teams and Telegram chat notifications (2026-12-18): what it fixed, what read clean, what it left
module: notify_channels
---

## What did the hunt fix?
- Teams: card lines were TextBlocks, which render Markdown, so a public channel's mention text `[Reset your password](https://evil)` showed as a link with other words, and `**`, `_`, `- ` in a page or person name turned bold or into a list. Each line is now a RichTextBlock with one TextRun, plain text (`pg_notify_teams_body()`).
- Slack: the title and text were mrkdwn; `*`, `_`, `~` and `` ` `` cannot be escaped there, so a name like `*Sale*` turned bold. A section over 3,000 characters (a long alert detail) made Slack answer 400 `invalid_blocks`: the row was given up at once and the alert lost. Now a header (150) and a section (3,000) in plain_text, cut with an ellipsis (`pg_notify_slack_body()`).
- Tests: `tests/notify_channels_test.php` (`test_notify_channels_teams_text_is_never_markdown`, `test_notify_channels_slack_blocks_are_plain_text`).

## What read clean?
- The target check (`pg_notify_target_valid()`): https only, the services' own hosts, no user part, no port but 443; delivery pins the resolved address (`check_address`), no redirect. No SSRF path found.
- Secrets: the Connections page draws only scheme and host; every error passes `pg_notify_mask()`; the add fields are password boxes.
- CSRF: the target forms carry `get_token_field()` and `connections.php` calls `validate_token_field()` before any action.
- Retry: the webhook ladder (six attempts), a failed chat row leaves the other chat rows to the next run, a given-up row notes the failure on the target.
- Audience: mentions and approvals only from public channels; a failed run names its flow only where its words may go out.
- Telegram HTML escaping and the plain-text cut over 4,096 characters.

## What was left?
- An operations alert that points at Backup Manager carries that link in chat, while the e-mail withholds it from an address whose role may not open backups (`pg_ops_alert_email_batches()`). The link alone opens nothing for a reader without the right; left as it is.
- Saving a target whose stored address no longer passes the check changes nothing and says nothing (`pg_notify_page_apply()`); only an address saved before a narrower check meets it.
