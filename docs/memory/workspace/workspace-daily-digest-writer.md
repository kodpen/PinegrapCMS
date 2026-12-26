---
name: workspace-daily-digest-writer
description: The daily digest's writer where nobody chose one: Pinegrap AI when ready, else Claude when ready, else Pinegrap AI (ws_digest_writer); a row that is on, or saved by an administrator, keeps its writer
---

## What counts as nobody chose?
- Nobody chose: no row, an empty writer, or a row that is off, has `by` 0 and names Claude (what the first read stored before step DW1). A row that is on is a choice, whoever wrote it: a digest copied from Claude's summary stays Claude's. An off row naming Pinegrap AI, or Claude with `by` set, is a choice too.

## Who writes it then?
- The writer is Pinegrap AI when `ws_ai_ready()`, else Claude when `ws_claude_ready()`, else Pinegrap AI: `ws_digest_writer()` (pure), applied in `ws_digest_config()` through `ws_digest_with_writer()`, so "Written by", the row's line, Claude's summary and the dashboard card read one value.

## Can a model assistant write it?
- Yes, once it passed its test and is ready (`ws_digest_writers()`, `talk-assistants-list.md`): it reads with its own application and writes in a channel it was added to, Pinegrap AI on or off. It is never the default. One that is not ready any more stays shown as "not ready" and writes nothing.

## What does a Save store?
- A Save stores what "Written by" shows. Off, picking another writer than the one shown sets `by` to the administrator saving (`ws_digest_by()`), so it reads as a choice; keeping Claude as shown does not.

## Why?
- Owner (2026-12-20, `workflow/decisions-made-product-270.md`): the default becomes Pinegrap AI; Claude stays a choice, a stored choice stays.

Related: docs/memory/workspace/workspace-daily-digest-setting.md, docs/memory/workflow/decisions-made-product-270.md, docs/memory/workspace/workspace-claude-daily-summary.md
