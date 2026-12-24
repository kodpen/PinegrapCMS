---
name: api-webhook-subscription-limit
description: How many event subscriptions one application may hold (50, 409 too_many_webhooks), the same subscription made twice (409 webhook_exists), and why 50 subscribers of one event drain
---

## How many subscriptions may an application hold?
- 50 (`api_webhook_subscription_limit()` in `includes/api/outbound/webhooks.php`). Architect (2026-11-17): a technical bound, raised from ten for automation platforms, which make one subscription per workflow trigger. PR #10128.
- `api_webhook_subscription_limit_reached($count)` answers true at 50 and above; `api_webhook_create_check()` takes the application's rows counted by `api_webhook_held_count()` (all statuses, stopped ones too) and refuses the next with 409 `too_many_webhooks`, "An application may hold {var:1} subscriptions." with the number from the function.
- The number is written nowhere else: the route description of `POST /webhooks` does not name it. `POST /webhooks` and the Events tab's "New subscription" both go through `api_webhook_create_check()` (`application-access-automation.md`). Test: `webhook_subscription_limit_test.php`.

## Do 50 subscribers of one event drain?
- Yes. One event writes one queue row per subscriber (`api_webhook_enqueue()`), so 50 rows. `api_webhook_dispatch()` is bounded by time, not rows: it claims and sends one row after another until its budget ends (15 s inside `job.php`, 20 s in `api_webhook_job.php`), and each send waits at most 10 s (5 s to connect). Fast receivers drain in one run; slow ones in the next runs, at least one row each run.

## What if the same subscription is made twice?
- Refused with 409 `webhook_exists`, with the first one's id in the sentence and as `error.id` (#19205, PR #19523): same application, same address (compared with its case), same events in any order, same group of channels. Before, a client that repeated `POST /webhooks` after a timeout heard every event twice, with two delivery ids and two secrets.
- Architect (2026-12-24): refused rather than answered with the first one, whose secret is shown once; the id lets an application that subscribes at every start go on with it. Subscriptions that exist stay; one that is `disabled` or was removed does not count, a `failing` one does. The refusal only ever names one of the application's own.
- `api_webhook_hold_new()` (`includes/api/resources/webhooks.php`), called above `api_webhook_store()` by `POST /webhooks` and the panel's "New subscription", takes a lock per application, so a retry that overlaps the first call is refused too. It is asked before the limit's refusal is given.
- With an Idempotency-Key the repeated call gets the first answer, secret included, before any of this runs.
- A change is held to the same rule: `POST /webhooks/{id}/update` (address, events, group, `active`), `POST /webhooks/{id}/retry` of a stopped one, and the panel's resume and Retry. Before, moving an address or switching one back on still made two alike.
- Two that are alike already stay: a save that makes no new pair passes, and nothing is deleted.
- Test: `api_webhook_repeat_test.php`.
