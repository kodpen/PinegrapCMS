---
name: api-settings-hunt
description: Second bug hunt of Application Access (api_settings.php), 2026-12-18: subscriptions of an expired or switched-off application, Send again and samples for them, what read clean
---

## What did the first hunt cover?
- `application-access-hunt.md` (#11826): logs, agent tab, new sheet, picker, allowed origins. This one read the subscriptions (drawer Events tab and the Event notifications card), devices, OAuth clients, the POST branches and the list.

## What does a subscription of an application that is sent nothing show?
- `api_app_hooks_blocked($app, $now)` (`includes/api/app_access.php`, pure) answers 'gone', 'expired', 'off' or '', the dispatcher's rule (`api_webhook_app_usable()`) with its reason; a test keeps the two in step.
- Event notifications card: pill "Not delivered" and the line "Registered by … - that application has expired, so nothing is delivered." (or "is switched off"). Before, it read only the status: an expired application's subscription showed Active.
- Drawer Events tab (`hooks_blocked` of the application's data): "Not delivered" and a line naming the reason with the way out under Overview. A stopped subscription keeps "Stopped".

## Why are Send again and Send a sample refused for them?
- The dispatcher deletes what it picks up for such an application (`api_webhook_deliver()`). Send again reset the held and given-up rows, so it threw them away; Send a sample said queued and was deleted the same way.
- Both buttons are hidden (drawer and card) and both POST branches refuse with "Nothing is sent while this application has expired / is switched off …" (`api_settings_hooks_blocked()`), so the held rows wait until the application is on again.

## Which writes clear the System Status cache?
- Every branch that changes or removes a subscription: Stop/Resume, Send again, New subscription, Remove, and an application's delete when it had subscriptions (`pg_system_status_forget()`; a test reads the branches). Remove and delete missed it: the Webhooks tile kept a removed subscription for ten minutes.

## What read clean?
- Webhook branches find the row by `id` and `app_id`; the rank check covers them; an orphan subscription (application deleted) can be stopped and removed from the card.
- Device sign-out deletes the device row and its rate rows; an application's delete takes its devices, subscriptions and queue, Workspace commands and answers.
- Escaping: list, card and OAuth client rows through `h()`; the drawer's script through `esc()`; `APPS` is JSON without unescaped slashes, so no `</script>`.
- Masked addresses (scheme and host) everywhere a subscription is shown or logged.

## What does a refused drawer Save show?
- The error, and the same drawer open again on the tab of the fault (Overview for name, description, IP list, rate, with Advanced unfolded for the last two; Permissions for Send e-mail without approval) with every typed value of every tab, the head keeping the saved name. Before, the drawer closed and the typed values were lost.
- `api_app_drawer_typed()` (`includes/api/app_drawer_view.php`, pure) keeps only the drawer's own fields, cut to 5000 characters; no secret or token is ever handed back. Session `api_drawer_typed`, read once, as the AI agent tab's `api_agent_typed`; the script opens `openApp(id, {tab, typed})` over the saved row (`tests/api_app_drawer_typed_test.php`).

## What was left?
- System Status's Webhooks tile reads only the application's status, not its expiry (outside this screen).

Related: docs/memory/api/application-access-hunt.md, docs/memory/api/api-webhook-queue.md, docs/memory/api/application-access-automation.md
