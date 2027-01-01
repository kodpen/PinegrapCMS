---
name: api-webhook-events
description: Announcing webhook events: pg_announce() from any screen, contact helpers, the event catalogue, no events from bulk imports, Workspace channel events, queue, signature and retries
---

## How does code announce something?
- `pg_announce('<event>', array(...))` (`includes/fn/events.php`, loaded everywhere): it hands the event to the Workspace (`pg_event_record()`, only for the names in `pg_event_workspace_events()`) and queues it for the subscribers (`api_webhook_enqueue($event, $data, true)`). With no subscription listening to the event it returns before the Workspace's files are read (50 MB; #22989).
- One door: no product file but `pg_announce()` calls `api_webhook_enqueue()`; quiet callers pass `array('listeners' => false)` (`api-announce-door.md`).
- A model that writes under a lock or in a transaction announces after COMMIT and the lock (`pg_return_create()`); a status set before an outside call that may undo it (a refund before the payment service answers) is announced where the outcome stands, not by the move (commerce/order-returns-events.md).
- A new contact: `pg_announce_contact_created($id)`, which reads the e-mail address back unless it is passed second. Contacts put into or taken out of a contact group: `pg_announce_contact_group_members()`, one event per change, none when nobody moved.

## What must the event name be?
- A key of `api_webhook_events()` (`includes/api/outbound/webhooks.php`): an unknown name is dropped without a word (`api_webhook_event_is_valid()`). A module adds its own events through its seam; the core list wins a name it already has, so a module cannot redefine `order.created`.
- The catalogue text says what is NOT announced ("not bulk imports", "through the API").
- What `data` carries, field by field, with a sample: `api_webhook_event_payloads()` (`api-webhook-event-payloads.md`). A key added to an announcement gets its field and sample there, or the test fails.

## What is never announced?
- Bulk paths (contact import, campaign upload, design or theme import): one listing tells a receiver more than five thousand queue rows.
- Not a bulk path: Opt-In/Opt-Out Selected (Contacts). A receiver that mirrors consent must hear staff's no (architect, 2026-12-25): one event a changed address, at most `PG_LIST_SELECTION_MAX`.
- Money back without a return, a customer gone from the panel: `events-what-is-left-out.md`.

## How is it delivered?
- Queued, never sent in the request: `api_webhook_dispatch()` runs from `api_webhook_job.php` and the general `job.php`. Delivery goes through `api_http_request()` (https only, no redirects, no address inside the network), signed with `X-Pinegrap-Signature: t=<time>,v1=<HMAC-SHA256 of time.body>`.
- At most seven attempts (`api_webhook_max_attempts()`), the waits 1 min, 5 min, 30 min, 2, 6 and 24 h (`api_webhook_backoff()`): 32 h 36 min in all (chat targets, accounting sync and ad conversions share it). Only a network failure, 408, 429 or 5xx is retried (`api_http_should_retry()`); any other answer gives up at once. The sixth failed attempt marks the subscription `failing`; a given-up row is kept a week.
- Subscriptions are managed only with an application key (`webhooks:manage`); a device or an OAuth connection never holds that scope.

## What about Workspace events?
- A new `workspace.*` event carries `channel_id` in its payload (or `task.channel_id`, or a discussion's `thread.channel_id`): a subscription narrowed to a channel group filters by the channel's group, and an event with no channel never reaches it (`workspace-webhook-channel-groups.md`). Exception: `workspace.channel_group.*` (`workspace-channel-group-events.md`). Test: `tests/webhook_channel_group_test.php`.
- Flow runs (`workspace.flow.run.*`): announced once per move, words only for a public channel's run, never recorded for the workspace (`workspace-flows-run-events.md`).
- An event meant for one application (`workspace.app.mentioned`) is queued only for that application's subscriptions (`api_webhook_event_app_id()`; `workspace-app-mentioned-webhook.md`).
