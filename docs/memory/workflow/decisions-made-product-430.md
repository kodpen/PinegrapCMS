---
name: decisions-made-product-430
description: Decisions made, product part 430 (2026-12-28): on a site with Content rules a message's file and a private channel's task count as private material in a person's own talk too
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-429.md`.

## What counts as private material in a person's own talk? (architect, 2026-12-28)
- The rule stands (`workspace/content-rules-waits.md`): on a site with Content rules a text for visitors waits for a person's press when its request read private material.
- A file of a message, read by `read_file` or `view_image`, counts in a talk as in a flow's job, whichever channel the message stands in.
- A task counts when its channel is private or a direct message, by whichever call it is read. A task of an open channel does not.
- A file the person dropped into that same talk does not count: the talk is not counted by its place, and its files are part of it.

## Why?
- The measure is the rule's own: private is what the administrator who wrote the rules could not open by their role.

Related: docs/memory/workspace/content-rules-waits.md, docs/memory/workspace/workspace-content-rules.md
