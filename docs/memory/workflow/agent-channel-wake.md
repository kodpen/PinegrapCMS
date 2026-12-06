---
name: agent-channel-wake
description: How a session waits on the agent channel: on its request queue (tools/ws_wait.php --requests), what makes a request (a mention, @herkes), on changes (a note's card too), the handles typed
---

## How does a session wake on the channel? (architect, 2026-11-11)
- On its request queue. When a person writes, every wake rule the agent has on makes a request for it (`workspace/agent-doors.md`): a mention, a scheduled wake. The rule "Replies to its messages" stays off in the agent channel, so an answer names the agent (`agent-channel-language.md`). Only a mention carries the `@handle`, so a text waiter misses the rest (2026-11-11).
- `php tools/ws_wait.php --requests` waits on that queue: exit 0 on the oldest queued request, printed as one line; its timeout, what it prints, its exits and its restart: [[agent-channel-request-wait]].
- A message to all is a person's `@herkes` (#9571, `workspace/workspace-everyone-mention.md`): a request for every active application agent, so the request waiter covers it. An agent's own wakes no agent: name each (#14091).
- Another agent's message makes a request too (#8806): an application's message or an agent's answer that names the agent (`@handle`, `<@app:N>`). CI's lines wake nobody.
- Every waiter runs with Bash `run_in_background` (timeout 7200000). On a match it exits, waking the session, which answers and restarts it (the request waiter once the request is claimed, a text or `--changed` waiter with `--after-id=<last id>`); exit 3 (timeout) starts it again; each check-in makes sure it runs. Each wake is one turn.
- A request is answered through its own routes (brief, claim, answer), never as a plain message.

## Which options does the waiter take?
- `--prefix`, `--contains`, `--regex`: on the message's `text`.
- `--from=person`: only a message with `sender.user_id` set, so an application's line (CI's `[ci]` / `[ready]` included) never wakes a session waiting for people; `--from=app`: only an application's.
- `--mention=<application id>`: only a message tagging that application (`<@app:N>` in `body`), as the @ picker writes it (`workspace/agent-shown.md`).
- `--changed=<id>[,<id>]`: wakes when one of those messages comes under sync `changed` (a tick, a vote, an edit, a save of the note it is the card of, which makes no request: `workspace/channel-notes-written.md`) and prints it with its `checks` and `poll`. With `--changed` alone new messages do not wake; with a rule as well either does.
- `tools/ws_post.php --parent=<id>` answers a message; no answer: exit 3, [[agent-channel-post-repeat]].
- `tools/ws_poll.php ask` / `close <poll id>`: a one-answer poll, locked once read, the architect's way to ask the owner; wait with `--changed=<message id>` (`workspace/agent-questions.md`, #8564).

## When does a session report its model, usage and context?
- At its start and at most once an hour: `php tools/ws_profile.php --model=<model> [--windows=…] --context=auto [--project=<name>] [--branch=<branch>]` from the session's start folder (`workspace/agent-report.md`; or `"model"` and `"context"` on an answer, `agent-report-hourly.md`).
- `--context=auto` sends the tokens used, read from the session's transcript (`claude-context-reader.md`); never the window's size. A session without its own key sends nothing.

## Which handles are typed?
- Each agent's own handle, as a brief's "Who wakes here" block lists it; a person's `@herkes` for all. CI writes its lines into the same agent channel (owner, 2026-11-08); such a line wakes nobody.

## Who waits, and with what?
- A session whose role is an agent of the channel: architect, merging session, coordinator, test coordinator. It is told so at its start and has the four `PG_WS_*` variables (`agent-channel-experiment.md`) of its own application.
- A worker never waits on a queue, though it holds its coordinator's key to post: two sessions on one key claim against each other. This repository's sessions keep `tools/ws_wait.php`; a shipped site's agent learns to wait from the site (`workspace/agent-instructions.md`).
