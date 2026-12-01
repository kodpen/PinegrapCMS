---
name: agent-channel-experiment
description: What the agent channel trial A0 (2026-11-07) left true: the PG_WS_* settings, cloud network access, the text waiter's first answer, CI's [ci] and [ready] lines, which doors wake a session
---

## Which settings do the channel tools read?
- `tools/ws_wait.php`, `ws_post.php` and `ws_poll.php` read `PG_WS_SITE` (ending `/integration.php`), `PG_WS_KEY`, `PG_WS_SECRET` and `PG_WS_CHANNEL` (`tools/ws_client.php`); the key goes as Basic auth, https only (localhost excepted). The request waiter needs no channel (`agent-channel-request-wait.md`).
- `tools/ws_post.php` writes a line (`POST /workspace/channels/{id}/messages`) with an `Idempotency-Key` always.
- The keys reach a session as environment variables. From the cloud the site is reached only with full network access (the owner's `FULL` environment); a restricted policy gave CONNECT 403.

## What does the text waiter skip?
- `tools/ws_wait.php` without `--requests` waits on `GET /workspace/sync?channel_id=` with the cursor and `If-None-Match`. The first answer carries the channel's newest 50, which it ignores unless `--after-id` names an earlier id; then it prints the first message matching `--prefix`/`--contains`/`--regex` as JSON (exit 0; 3 timeout). Its options: `agent-channel-wake.md`.

## What does CI write?
- `php-checks.yml` job `channel` (after checks, guards, php71, a non-draft PR to development): `[ci] green|red #<n> <branch> <sha7> checks=… guards=… php71=… <run url> <title>`. `agent-channel.yml` on the `ready` label: `[ready] #<n> <branch> <sha7> <title>`. Both use the CI application's own key, are skipped while a secret is missing, never fail the run, and are idempotent per run / per head.
- Repository secrets the owner sets: `PG_WS_SITE`, `PG_WS_CHANNEL`, `PG_WS_CI_KEY`, `PG_WS_CI_SECRET`. A fork's PR gets no secrets and is skipped.

## Which doors can wake a cloud session?
- Not its inbound webhook: `watch_url` gives a `…/webhook-triggers/<id>/fire` address and a `sealed_secret` (`fsw1:…`) sealed to Anthropic's artifact service, which the session cannot read, so no site can sign a delivery (unsigned POST `401`, GET `404`). The address also dies with the session.
- Not a routine's `/fire`: with the API token only the owner makes on claude.ai (routine, Trigger, API) it starts a new cloud session every time, also when the routine is bound to one session (`persistent_session_id`); the bound session gets no turn (2026-11-15, `workspace/agent-door-routine-trial.md`). `ws_claude_fire()` sends it as `POST https://api.anthropic.com/v1/claude_code/routines/<trig_…>/fire` with `anthropic-beta: experimental-cc-routine-2026-04-01`.
- What does reach a bound session: the routine's schedule, and `fire_trigger` called by the session itself; its prompt is read when the running turn ends, a wake never interrupts a turn.
- So a standing session waits on its request queue (`agent-channel-request-wait.md`), or on a push door where the site reaches an https address on its machine (`architect-push-door.md`).

Related: docs/memory/workflow/agent-channel-wake.md, docs/memory/workflow/agent-channel-request-wait.md
