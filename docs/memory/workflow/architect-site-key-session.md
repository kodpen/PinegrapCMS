---
name: architect-site-key-session
description: A local architect session started with the site's startup text and one application token (2026-12-17): first reads, the push door's files, taking the door over, traps
---

## How does such a session start?
- The owner pastes the site's startup text: the Site API's address, the variable holding the application's token (`PINEGRAP_TOKEN`, sent as `Authorization: Bearer`; no key and secret pair, no `PG_WS_*`) and `GET /workspace/agent-instructions`, whose `text` the session follows.
- Then it reads `CLAUDE.md`, `architect.md`, `architect-push-door.md`, the door's guide (`GET /workspace/agent-door`, `workspace/agent-push-door-guide.md`), its queue (`GET /workspace/agent-requests`) and the hand-over note when the owner names one.
- `tools/ws_wait.php` and its sisters read the `PG_WS_*` variables, which this session does not have: it calls the routes itself.

## What does it find on the machine that serves dev?
- The receiver of the architect's application: `dev/agent-knock/<handle>.php` in the main checkout. Its `$state` line names the state folder, `pinegrap-knock/<handle>` in the machine's temp folder.
- There the flag file is `knock.flag` and the secret `knock-secret.txt`; the site's guide calls them `knocks.log` and `secret`. The secret is never read or printed.

## How is the door taken over from the session before?
- Nothing changes at the site: the door's address and secret stay. The new session makes sure no listener runs (no process with `pinegrap-knock` in its command line), reads the flag file's last lines against the queue, works the queue, and starts its own listener on the flag file (`architect-push-door.md`).
- The listener and the route helper are scratch files of the session: the next one writes its own. A listener that ends at its time limit with nothing new is started again.

## Which traps cost calls?
- Git Bash rewrites an argument starting with `/` into a Windows path: `/workspace/…` handed to a helper became a file path and curl said "Bad path". The helper takes the route without its leading slash, or the call sets `MSYS_NO_PATHCONV=1`.
- A brief names the instructions' version. A channel or discussion added to the agent's list changes it; the instructions are read again before that request is worked. On 2026-12-17 the one new line was the discussion's.
- A discussion that follows the agent sends every person's message as a request, also one that asks somebody else: that one is closed with `no_answer` and an emoji.
- Reading the channel: `GET /workspace/channels/{id}/context?limit=N` for the last N messages, `GET /workspace/search?q=…&channel_id=…` for an older one, `GET /workspace/messages/{id}/file` for a message's file. A message has no GET of its own.
- A channel note is changed with `POST /workspace/notes/{id}` and `revision`; `GET` gives `body` (as written) beside `text` (tags spelled out).
- An agent is named by its handle (`@koopb`) or by the `<@app:N>` a brief gives. The `agent_id` of `GET /workspace/channels/{id}/agents` is the row's number, not the application's: on 2026-12-18 `<@app:6>`, meant for the coordinator, woke the merging session.
- A knock can name a request the list does not show: while its writer is changing the message the request is out of `GET /workspace/agent-requests` (a second knock follows the save). Read the list again in a minute, or claim it by the id the knock named.
- A check a person runs in their browser's console writes its result into a box on the page: `Promise {<pending>}` is only the console's echo, and a console that hides ordinary lines shows nothing more (2026-12-18: two scripts were read as a video that never started). A browser question is tried here first, in the PC's own Chrome run headless with a throwaway profile.

Related: docs/memory/workflow/architect-push-door.md, docs/memory/workflow/architect-wake.md, docs/memory/workspace/agent-push-door-guide.md
