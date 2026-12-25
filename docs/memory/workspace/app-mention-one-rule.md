---
name: app-mention-one-rule
description: The @ list of a channel or discussion offers the applications a mention reaches: the list and the sending ask one function; the line the writer gets for an application that was not told
---

## Which applications does the @ list offer?
- Those a mention there reaches at that moment (architect, 2026-12-25; PR #20325). The list (`ws_app_mention_reached()`, `includes/workspace/app_handles.php`) and the webhook queue (`api_webhook_enqueue()`) ask one function about each subscription: `api_webhook_hook_refusal()` in `includes/api/outbound/webhooks.php`.
- It answers why an event is not queued: `event`, `application` (stopped, expired, owner gone), `scope` (the permissions in force, [[event-subscription-permissions-in-force]]) or `group`. A new condition of the queue goes in there, never into the loop beside it.
- Before the queue comes the announcing: `ws_app_hears_mentions()`, `ws_app_reads_channel()` and, in a direct message, `ws_direct_event_quiet()`. The list asks the same three.
- A failing subscription counts as reached: its events are kept for it.
- An application is settled once and an owner is read once: 5 queries for 1 application and for 30 with five subscriptions each (before: 3 and 32).

## What does the writer read about one that was not told?
- Its owner does not read the channel: the line of [[workspace-app-mention-unread-line]].
- Any other cause (stopped, expired, deleted, a right that is gone, no subscription that hears mentions here): "@acme was not told about your message: mentions in this channel do not reach it." It names no cause (`ws_app_mention_untold_line()`). Before, nothing was said.
- An application is told when the queue took the event: `ws_message_tell_apps()` reads the count `pg_announce()` answers. The announcing itself does not wait for a subscription, as the site's own listeners hear it.
- A registry agent the channel allows is reached through the registry and never named.

## And a handle typed by hand?
- `@order-bot` typed without picking becomes the application's tag, so it is told or named in the line ([[workspace-typed-mention]]). Before, it stayed text and nobody was told.
- Only an application with a subscription to mentions, stopped and expired ones included; any other handle stays text without a line, so a guess tells nobody which integrations the site has (`ws_app_typed_entries()`).

## Who gets the line?
- The panel's send and edit: `notice` (`ws_message_writer_notice()`).
- The API: `mention_notice` (null when all were told) of a message written or changed, a file posted, a poll asked and an agent's answer.
- Pinegrap AI's channel tools: `notice`; Claude's route for them: `mention_notice`.
- Not: a voice message, a forward, a scheduled message.

## Tests?
- `tests/workspace_app_mention_reach_test.php` runs one list of applications through the real list and the real sending over an SQLite database (`tests/helpers/app_mention_run.php`), in a public channel, a private one, a discussion and a direct message. A new condition gets an application there.
