---
name: decisions-made-product-322
description: Decisions made, product part 322 (2026-12-23), the architect's calls: a table column's type change converts what names it, a repeating task's copy keeps its channel, who gets a team device token
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-321.md`.

## What becomes of conditions that name a workflow table's column when its type changes? (architect, 2026-12-23, #18899)
- A change between Number and Money, or of a money column's decimals, converts every typed condition and value that names the column together with the cells: same transaction, same conversion. That is the boxes of flows ("where", cells; the draft and the published one) and a Data widget's Filter.
- One that cannot be converted refuses the change and is listed with the cells. No right on the flow or the page is asked for.
- The confirmation and `dry_run` name them; each flow keeps a history line. A value known only at run time (a variable) is named, and the change goes on by the person's yes.
- A private flow is counted, never shown: "N flows you cannot open". One that refuses reads "a flow of" its owner's name and nothing else. A page with a Data widget is named only to a reader who may open it.
- Why: the cells changed their meaning and the conditions kept the old one, so a flow went on comparing against a figure a hundred times off.

## Who is a repeating task's copy made as, and where? (architect, 2026-12-23, reading of part 204)
- In its channel, as the setter while that person can post there; else as the newest copy's first assignee who can post there; else the series stops and the channel is told. A copy is never made without its channel.

## Which account gets a team device token? (architect, 2026-12-23)
- One that holds a team right: a scope beyond its own account and the content review pair, a role above User, or a User who may edit at least one folder.
- Asked at sign-in, at pairing and on every call; a token of an account that no longer passes stops at its next call. Nothing is swept.

Related: docs/memory/workflow/decisions-made-product-204.md, docs/memory/api/api-device-sessions.md
