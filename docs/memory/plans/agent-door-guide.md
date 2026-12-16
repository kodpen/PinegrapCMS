---
name: agent-door-guide
description: Plan (owner 2026-12-16): the Site API tells an agent how a push door is set up (GET /workspace/agent-door), a copy box for the person, the Push choice's line; step ADG1
priority: 6
---

## What is it for?
- Owner (2026-12-16): "api de dürtme kapısı tarifini pinegrap a uyarlayarak temiz şekilde paylaşalım. dürtme kapısı dediğimde yanlış anlaşılabiliyor".
- Today an agent told to set up a push door finds nothing on the site: its instructions say only how to wait, the form says a knock "never wakes an open session", and the recipe is only in `workflow/architect-push-door.md`.

## What does the route give?
- `GET /workspace/agent-door`, for the agent's own key, served as `agent-instructions` is (`workspace:read`, `'mcp' => 'agent'`, schema). Returns `{door, address_host, last_knock, failures, error, text}`; never the address's path or the secret.
- `text` is a pure function, English only (`workflow/decisions-made-product-92.md`), in this order:
- The two doors. Poll: the agent reads its list. Push: the site sends a signed POST to an https address when a request is queued. A knock starts nothing by itself: what stands at the address wakes the agent.
- What an address can be: a routine's fire address (a new run each knock); a service of the agent's own that starts a run; a receiver on the agent's computer, for a session that stays open.
- The knock, exactly: method, body fields, headers, the signature's formula, the timeout, a 2xx as heard, the retry and its hold; the request stays in the list.
- The receiver: its checks in order and its answers (405; 503 with no secret; 403 for an old timestamp, a body over 2,000 bytes or a wrong signature; 204); it adds a line to a file and prints nothing. One reference in PHP.
- The listener: a background command of the open session that reads the list once at its start, then sleeps on the file's size and ends when it grows; its end is the wake. One at a time, started again after every worked list.
- The secret: 32 random bytes as hex in a file only the receiver reads, never printed or written into a message; the person copies it from the file.
- What the person does: the agent's form, "Door" Push, "Push address", "Push token". The check: a GET answers 405, an unsigned POST 403, then "Knock now".
- What goes wrong: no address the site can reach (stay on poll); the secret's file lost (503, a new secret); a failed knock seen only at the retry or at the listener's start.
- The figures in the text (timeout, hold, limits) are read from the code that knocks, never typed twice.

## What changes around it?
- The instructions' wait lines gain one sentence naming the route, for the poll and the webhook door.
- The form's Push choice no longer says a knock never wakes an open session. Its line: "for an agent with an address the site can reach: a routine starts a new run on each knock, a receiver on the agent's own computer wakes its open session". The routine help under the address stays.
- The agent's drawer, under "Start text for the agent": a second box of the same look with Copy, "Push door text for the agent". A short English text: read `GET /workspace/agent-door`, build what it describes, say the address and where the secret's file is, never the secret. Application agents only.
- No table, no column, no setting.

## The step (claim as `[plan:agent-door-guide] ADG1 — the push door's guide`)
The plan's holder marks lines `free`; a line without the word waits.

- ADG1 (M) `free` The route, its text, the instruction sentences, the choice's line, the box. Tests, red first: the text's parts and figures, another caller refused, no address path or secret in the answer, the box's text. Screen check: the form's Door choices and the drawer's two boxes. Memory: `workspace/agent-door-guide.md`, `agent-door-words.md`, `agent-instructions.md`; `workflow/architect-push-door.md` then points at the route. The architect deletes this plan after it lands.

Related: docs/memory/workspace/agent-doors.md, docs/memory/workflow/architect-push-door.md
