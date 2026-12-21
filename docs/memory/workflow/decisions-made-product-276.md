---
name: decisions-made-product-276
description: Decisions made, product part 276 (2026-12-21): Pinegrap AI reads a person's own plans only with that person's own permission and only in their own talk with the assistant
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## May Pinegrap AI read a person's own plans? (owner, 2026-12-21, agent channel poll, message 4934)
- Before: no assistant and no application read a private plan; only the person's own device and their own Claude connection with "My plans" ticked did (`workspace/workspace-personal-plans-api.md`). Two rules of his met: private is the rule, no assistant shows a plan (`workspace/workspace-personal-calendar-rules.md`), and Pinegrap AI has no feature less than Claude (2026-12-20, `plans/pinegrap-ai-claude-parity.md`).
- Asked while the reading step met the plans' route, which refuses every application key.
- Owner: "Kendi izniyle, yalnız özel konuşmasında". Not chosen: not at all; in the own talk with no permission asked.
- So: the person switches it on themselves, and Pinegrap AI then reads that person's own plans only in their own talk with the assistant. Never in a channel, a task, the daily digest, or for somebody else.

## How did the architect settle it? (architect, 2026-12-21)
- The permission is a switch in the talk itself, off for everybody and kept for the session, as "Watch my screen" is: nothing is stored, no schema.
- Reading only, the asker's own plans only; a plan opened to them by another person is not read.
- The route keeps refusing an application key; the assistant reads on the site through the plans' own module and its gate.
- The meeting link, asked with it, needed no decision: it gives what the person's booking page already publishes (step PP3d).
- Step PP20, `plans/pinegrap-ai-claude-parity-steps-6.md`.
