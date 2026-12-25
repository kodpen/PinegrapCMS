---
name: cloud-worker-keys
description: Plan (owner 2026-12-21; may start any time since 2026-12-23): look whether cloud workers can reach the agent channel and GitHub through an access bundle and hold no key; one step, the architect's
priority: 6
---

## What is asked?
- Owner (2026-12-21), on the Claude Code documentation page "Self-hosted Agent Proxy": "lansman sonrası bakılacak diye plana ekle o zaman". Owner (2026-12-23, `workflow/decisions-made-product-308.md`): the reading may start any time; a setting in an account is made by him.
- Today a cloud worker has no agent channel key: a question goes under `## Decision question` in its PR body (CLAUDE.md, Working mode 10), and `gh issue`, `gh pr` and search are blocked there. The architect and the merging session hold their keys in environment variables on the owner's machine.

## What did the page say? (read 2026-12-21)
- A self-hosted Agent Proxy runs in one's own network, between sessions on self-hosted runners and the services they call. It checks each request with Anthropic, adds the credential saved for the request's host and forwards it: a session uses a service and never holds its key. Public beta; it needs Claude Tag set up and a machine of its own.
- It is not for today's arrangement: the workers run in Anthropic-hosted cloud environments, not on runners of ours.
- Its limits would hurt here: git over SSH and GitHub's GraphQL API do not work through it, WebSockets to other hosts fail, and a session behind it may not start a session in an Anthropic-hosted environment, which is how a coordinator starts workers.
- The lead worth following: the page names a separate Agent Proxy that Anthropic runs for Anthropic-hosted environments, and says a bundle (a named set of connectors, allowed domains and saved credentials) switched to "Everywhere" also reaches cloud sessions started from Claude Code on the web.
- Its advice for a saved GitHub credential: a fine-grained or GitHub App token without administration permissions.
- Not read: the pages on the Anthropic-hosted Agent Proxy, its setup, and what is sent to Anthropic.

## Which step?
The plan's holder marks lines `free`; a line without the word waits.

- CK1 (S, the architect's) Read the pages not read and write what a bundle would give the cloud workers.

## What does CK1 write?
- What a worker could reach with no key of its own: the agent channel's routes of the Site API on the dev site (ask the architect, read a brief), GitHub's REST API with a token that cannot administer.
- What it needs: Claude Tag, the organisation's settings, which plan; what it costs.
- What reaches Anthropic from a worker's requests, and which hosts, methods and paths a bundle would allow, the narrowest that does the work.
- What breaks: the limits above, checked against the Anthropic-hosted proxy, which may differ.
- Then one poll to the owner in the agent channel: set it up or leave the keys as they are. The organisation's settings and every saved credential are the owner's: the step sets nothing up and saves no key.
- No product code and no schema; the architect writes it, no worker takes it.

## Close-out
- The architect deletes this file. The owner's answer goes to the decisions list; if it is set up, how a worker reaches the channel goes to `workflow/architect-asking.md` and CLAUDE.md's Working mode 10.
