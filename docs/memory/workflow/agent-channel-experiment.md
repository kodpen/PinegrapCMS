---
name: agent-channel-experiment
description: What the agent channel trial A0 (2026-11-07) left true: the PG_WS_* settings, cloud network access, the text waiter's first answer, why CI writes no line there, which doors wake a session
---

## Which settings do the channel tools read?
- `tools/ws_wait.php`, `ws_post.php` and `ws_poll.php` read `PG_WS_SITE` (ending `/integration.php`), `PG_WS_KEY`, `PG_WS_SECRET` and `PG_WS_CHANNEL` (`tools/ws_client.php`); the key goes as Basic auth, https only (localhost excepted). The request waiter needs no channel (`agent-channel-request-wait.md`).
- `tools/ws_post.php` writes a line (`POST /workspace/channels/{id}/messages`) with an `Idempotency-Key` always.
- The keys reach a session as environment variables. From the cloud the site is reached only with full network access (the owner's `FULL` environment); a restricted policy gave CONNECT 403.

## What does the text waiter skip?
- `tools/ws_wait.php` without `--requests` waits on `GET /workspace/sync?channel_id=` with the cursor and `If-None-Match`. The first answer carries the channel's newest 50, which it ignores unless `--after-id` names an earlier id; then it prints the first message matching `--prefix`/`--contains`/`--regex` as JSON (exit 0; 3 timeout). Its options: `agent-channel-wake.md`.

## Does CI write into the channel?
- No. A worker hears how its checks ended through its PR's subscription, a ready PR is known by its `ready` label, and the merging session waits on GitHub (`merger-wake.md`).
- Until 2026-12-24 a job of `php-checks.yml` wrote a `[ci]` line and `agent-channel.yml` a `[ready]` line. The job waited for a machine of its own after the checks (34 minutes on #18954, to run 25 seconds) and GitHub called the run finished only then, so workers of green PRs heard nothing. No line arrived either: the site refused the key (401) and the job could fail in silence.
- The repository secrets `PG_WS_SITE`, `PG_WS_CHANNEL`, `PG_WS_CI_KEY` and `PG_WS_CI_SECRET` are read by nothing. The product's own `[ci]` lines: `api/api-github-channel-links.md`.

## Which doors can wake a cloud session?
- Not its inbound webhook: `watch_url` gives a `…/webhook-triggers/<id>/fire` address and a `sealed_secret` (`fsw1:…`) sealed to Anthropic's artifact service, which the session cannot read, so no site can sign a delivery (unsigned POST `401`, GET `404`). The address also dies with the session.
- Not a routine's `/fire`: with the API token only the owner makes on claude.ai (routine, Trigger, API) it starts a new cloud session every time, also when the routine is bound to one session (`persistent_session_id`); the bound session gets no turn (2026-11-15, `workspace/agent-door-routine-trial.md`). `ws_claude_fire()` sends it as `POST https://api.anthropic.com/v1/claude_code/routines/<trig_…>/fire` with `anthropic-beta: experimental-cc-routine-2026-04-01`.
- What does reach a bound session: the routine's schedule, and `fire_trigger` called by the session itself; its prompt is read when the running turn ends, a wake never interrupts a turn.
- So a standing session waits on its request queue (`agent-channel-request-wait.md`), or on a push door where the site reaches an https address on its machine (`architect-push-door.md`).

Related: docs/memory/workflow/agent-channel-wake.md, docs/memory/workflow/agent-channel-request-wait.md
