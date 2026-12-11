---
name: decisions-made-schema-59
description: Decisions made, schema part 59 (2026-11-29): team talks are stored as Workspace messages, a visitor's and a customer's talk stay in the chat tables (poll 274); it turns "no DM type in the Workspace"
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-58.md`.

## Where are the panel's talks stored? (owner, 2026-11-29, agent channel poll 274, message 16022)
- What led to it. Owner (message 15991): the chat balloon lies on Save buttons; chat goes on in the Workspace's style, with direct messages as in Slack, also with agents and assistants, and a talk carried into a channel. On the drawing of the screen (`ui/chat-entry-drawing.md`): "bu çizim bence mantıklı geldi ama ileri dönükte düşünmek gerekiyor".
- Asked with the three ways drawn side by side and what each costs later (`ui/chat-entry-drawing/store.html`; removed once built, in git at `592ad1f18a`), the screen being the same in all three.
- Owner: "Ekip Çalışma Alanı'nda, dış konuşma sohbette".
- Decided: a talk with a team member, an agent or an assistant is a Workspace message. A site visitor's and a customer's talk stay in the chat tables with all they have today: the site's balloon, the operator, the retention time, the support request.
- Not chosen: all in the chat tables (every message feature thought of twice from then on; agents' queue and answers written a second time for chat); all in the Workspace (the whole of the chat data moved, the live customer channel rewritten, the rule "a customer never reaches Workspace data" put at risk).
- What it turns: the Workspace's founding rule "no DM type in the Workspace, no migration of `chat_*`" (`workspace/workspace-module-decisions.md`). The first half is turned for team talks; `chat_*` stays for the outside.
- What it costs, as the poll said: with the Workspace off, direct messages still run on the Workspace's message code (incoming e-mail and flows already do); the switch then opens only channels and tools. The team's old talks are moved once.
- The schema part of it: a kind of conversation for a talk of two is added to the Workspace, and the team's old talks in `chat_*` are moved by a migration step that can be run twice. Which column or table carries the kind is not fixed by the poll: the chat plan's census proposes it, and the architect asks again only if it needs more than the kind and the move.
- First step whatever the rest: the launcher leaves the panel and the main menu gets its "Chat" row (issue #12515).
- Running sites: nothing changes until the plan's steps land; the visitor's side never changes.

Related: docs/memory/ui/chat-entry-drawing.md, docs/memory/workspace/workspace-module-decisions.md, docs/memory/workflow/decisions-made-schema-58.md
