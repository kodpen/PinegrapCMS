---
name: workspace-flow-changed-event
description: Webhook event workspace.flow.changed: a flow made, published, paused, resumed, taken over or deleted; where each move is announced once, the body, when its name goes out, what is not announced
---

## Which moves, from where?
- `includes/workspace/flow_change_events.php`: `ws_flow_announce_changed($flow_id, $change, $by)`, `change` one of `ws_flow_change_kinds()` (made, published, paused, resumed, taken_over, deleted); another word announces nothing.
- Called by the model functions, so the screen, the API and Pinegrap AI share it: `ws_flow_save()` for a new flow only (after the INSERT), `ws_flow_publish()`, `ws_flow_pause()` and `ws_flow_resume()` (after their counted UPDATE), `ws_flow_bin()` only when its UPDATE took the row (`$binned`), so a second delete is not told.
- Listed in `ws_webhook_events()` with scope `workspace:read`; picked by the flows module with the Workspace off (`automation-flows-api.md`). Never recorded for the workspace: no flow starts on it.

## What is not announced?
- A draft saved again, a version brought back into the draft, a share: the flow's draft has no event.
- The flows the site makes of old scheduled actions (`scheduled_convert.php`): a conversion, not a person's move.
- The e-mail campaign profile switch (cron, `pg_profile_flow_switch_chain()` in `includes/fn/campaign_profile_switch.php`): a conversion too. Its writes run under `ws_events_hush()`, so no made, published or paused goes out. Before (#14487), made and published went out with the profile's owner as `by`, and a refused publish deleted the draft with no deleted after made, so a receiver kept a flow that never existed. PR #14502.
- The runs a deleted flow cancels (`workspace-flows-run-events.md`).
- A move of a flow another request deleted meanwhile: `ws_flow_change_told()` (pure) lets a binned row tell only `deleted`. A publish racing a delete wrote its version, found the row binned in its UPDATE and still announced `published` after `deleted` (bug hunt 2026-12-08).

## What does the body hold?
- `ws_flow_changed_body()` (pure), the row read again after the move: `id`, `channel_id` (home channel, null for none; key rule of channel groups), `name`, `change`, `status` (draft, live, paused, binned), `version` (live version number, null before the first publish), `owner_id`, `by`.
- `name` only when `ws_flow_changed_words()`: published once (`version_id` > 0) and the home channel public, where its readers see it on the Flows list; else null, as a run of a channel that is not public.
- Fields and sample: `ws_webhook_event_payloads()` (`api/api-webhook-event-payloads.md`).

## How is it tested?
- `tests/workspace_flow_change_events_test.php`: the body against the catalogue's fields, the words rule, the catalogue line and scope, each move once after its write, only this file announces it.
- `tests/campaign_profile_switch_test.php`: the switch's flow moves run inside its hush, released afterwards.
