---
name: notification-channels
description: Chat notification channels (includes/fn/notify_channels.php): Slack, Teams and Telegram targets, the pure builders, the settings card and the Test button
module: notify_channels
---

## What is it?
- Slack incoming webhooks, Microsoft Teams incoming webhooks or Workflows, and a Telegram bot as targets of operations alerts (`pg_ops_alert_codes()`) and chosen Workspace notifications (a mention of the site's app, a flow run failed, an approval requested). Built in #5075 (owner 2026-11-02; shape decided in #5076).

## What is built?
- `pg_notify_message()` (pure): title on one line, text, an http(s) address or '', level `error`/`warning`/`info`, site name. `pg_notify_alert_message()` makes one from an alert code (error type: `error`, else `warning`).
- One builder per kind, pure: `pg_notify_slack_body()` (mrkdwn fallback text with `&`, `<`, `>` escaped since #16225, so a `<!channel>` in a name calls nobody; Block Kit header, section and context as plain_text, cut to 150 / 3,000 characters, and a button).
- `pg_notify_teams_body()` (a `message` carrying one Adaptive Card 1.4, each line a RichTextBlock with one TextRun, an Open action), `pg_notify_telegram_body()` (sendMessage in HTML mode, `<`, `>`, `&` escaped; over 4096 characters it is cut as plain text so no tag stays open).
- Why plain text in Slack and Teams? A Teams TextBlock renders Markdown, so `[Reset your password](https://…)` in a mention drew a disguised link; Slack mrkdwn has no escape for `*`, `_`, `~`, `` ` ``, and a section over 3,000 characters or a header over 150 makes Slack refuse the whole message (given up, never retried). Changed in the chat channels hunt (`notification-channels-hunt.md`).
- `pg_notify_target_valid()`: Slack only `https://hooks.slack.com/services/…`; Teams only hosts ending `.webhook.office.com`, `.logic.azure.com`, `.api.powerplatform.com`; no user part, no port but 443 (Workflows and Logic Apps hand out `https://…logic.azure.com:443/workflows/…`, refused before #16225).
- Telegram: a bot token `<digits>:<key>` and a chat id (number or `@name`). `pg_notify_request()` answers the address, JSON body and headers, null for a target that fails the check, so nothing is sent to an address that is not the service's.
- Tests: `tests/notify_channels_test.php` (every alert code through every kind, escaping, target checks).

## How is it delivered?
- `notification-channels-delivery.md`: the sealed targets, the queue rows, the masking of secrets.

## Where is the screen?
- Since CX11j2 (#11215) each service's page of Connections (`connections.php?service=slack`, `teams`, `telegram`) lists its targets (name, alert codes, Workspace events, Delete, "Save and send a test") and adds one: `ui/connections-chat-notify-page.md`. The test (`pg_notify_test()`) posts at once outside the queue; its text (`pg_notify_test_message()`) names the service's page of Connections, not Site Settings (#16225).
- Site Settings › Updates and maintenance › Chat notifications (`pgset-chat-notify`) only says how many targets each service has and leads there.
