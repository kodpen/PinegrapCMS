---
name: decisions-made-schema-101
description: Decisions made, schema part 101 (2026-12-24), owner: a table the open version adds is created in its last shape, a beta database too is brought to it; no create-then-change inside one version
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. It carries on schema part 28 (`decisions-made-schema-28.md`): what the open version gave up leaves the step that added it.
- How it is done: `release/open-version-creates-last-shape.md`. Built by PRs #20119 (the fold of 28 tables) and #20351 (the test).

## In what shape does the open version create its tables? (owner, 2026-12-24, in the architect's window)
- Owner (2026-12-24): "hatalı tablolar beta da yayınlanmış olsa dahi son güncel haline göre yapılandırılsın". A table whose shape was wrong is given its present shape, also where a beta build already carried the wrong one.
- "2026.11.0 yayınlanıdğında yazıp çizip bozan veri tabanı tabloları istemiyorum aynı sürüm içinde değişiklikler ivedilikle doğru şekline sokulsun". The released version does not create a table and then change it; a change inside the same version goes into the right place at once.
- Asked about a line that freezes the release's scope, he said he names the day himself: "ben karar verdiğimde söylerim zamanı". No poll is opened for it.

## What did the architect read into it? (2026-12-24)
- It holds for what only the open version's steps create: a table, and a column or an index the version adds to an older table. What a released version brought is changed by a step as before.
- The creating step holds the last shape. A later step that adds to it stays only for the databases that ran the earlier shape (development, beta, demo) and does nothing on a site upgrading from the released version.
- "At once" is the same PR: the PR that changes such a table edits the creating step and adds the catch-up step beside it. No census is waited for.
- A database's end state does not change by this: the same tables, columns, indexes and rows, reached in one move.
- What was measured that day: of 182 tables 2026.11.0 creates, 28 are changed again by its own later steps (95 changes; `ws_mail_items` thirteen times), and three columns it adds are then retyped (`gift_cards.kind`, `ws_ai_changes.applied_by_kind`, `user.user_email_verified_at`).

Related: docs/memory/release/open-version-creates-last-shape.md, docs/memory/release/released-vs-open-version.md, docs/memory/workflow/decisions-made-schema-28.md
