---
name: decisions-made-workspace-62
description: Decisions made, workspace part 62 (2026-12-06): a channel's own task fields (BD10) and a read-only share link of a channel's board (BD12) are built in 2026.11.0 as drawn, with their schema
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-workspace-61.md`.

## Are a channel's own task fields built? (owner, 2026-12-06, agent channel poll 58, message 829)
- Plan workspace-board-depth (built: `workspace/workspace-board-overview.md`), step BD10: a channel defines up to 10 fields for its tasks (text, number, money, date, person, status, checkbox); shown as rows in the task drawer, two of them on the card; a Flows condition; read and written in the API.
- Asked with three ways. Owner: "Şimdi, 2026.11.0'da".
- Not chosen: "Müşteri isteyince" (proposed: workflow tables' free columns meet the need today); "Sürümden sonra".
- Schema approved with the answer: table `ws_channel_task_fields` and column `ws_tasks.fields`. A table or column they do not name is asked anew.

## Is a read-only share link of a channel's board built? (owner, 2026-12-06, agent channel poll 59, message 830)
- Step BD12: who may share in the channel makes a link from the Board tab; whoever opens it reads the board's columns and cards without being a member: title, column, labels, due date, progress. People's names only when the link's switch is on; no description, notes or files. Days, taking back and the count of opens as the share links have them today.
- Asked with three ways. Owner: "Şimdi, 2026.11.0'da".
- Not chosen: "Sürümden sonra" (proposed: every surface opened outward wants its own security review); "Yapılmasın".
- Schema approved with the answer: the value `board` in `ws_share_links.kind`. The step keeps a security step of its own before the ready label.
- The switch's column, asked apart (agent channel poll 61, message 873). Owner: "Evet, sütun eklensin": `ws_share_links.show_people`, 0 or 1, 0 by itself. Not chosen: "Düğme olmasın".

## How do their screens look? (owner, 2026-12-06, agent channel polls 62 and 63, messages 883 and 884)
- Asked with the sheet `workspace/workspace-board-depth-drawing/fields-share.html` (removed once built; in git at `592ad1f18a`): boards A to C for the fields, E and F for the share link. Owner, to both: "Çizildiği gibi".
- Not chosen: "Kartta alan gösterilmesin"; "Kartta daha az bilgi" (the shared card with its title and column only).
- What the sheet settles: `workspace/workspace-board-depth-fields-share-drawing.md`.

## What does it change for running sites?
- Nothing until used: a channel without fields and a board without a link read as today. Today's share links keep their kinds, ends and addresses.

## What are the architect's readings, not his words?
- BD10 is cut in three steps, each one PR: BD10a the schema, model and API, BD10b the screens, BD10c the Flows condition (`workspace/workspace-task-fields.md`). "On the card" is kept in a field's `options`, not in a column.
- Owner (2026-12-03): no step of this plan starts without its drawing. BD10a draws no screen and started first; BD10b, BD10c and BD12 were freed with the answers above.
- A board link is made by who may post in an agent channel, as its other links are, and in any other channel by who manages the channel.

Related: docs/memory/workflow/decisions-made.md, docs/memory/workspace/workspace-board-overview.md, docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/share-links.md
