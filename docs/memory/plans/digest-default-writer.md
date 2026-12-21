---
name: digest-default-writer
description: Plan (owner 2026-12-20): the daily digest's writer is Pinegrap AI where nobody chose one; one step DW1 in includes/workspace/digest.php, no schema, no screen drawn
---

## Why?
- Owner (2026-12-20, `workflow/decisions-made-product-270.md`): the digest was written by Claude wherever nobody had chosen; the default becomes Pinegrap AI. Claude stays a choice and a stored choice stays.
- Today `ws_digest_normalize()` reads any writer but `ai` as Claude, and `ws_digest_seed()` writes Claude into the row the first read makes, also when Claude's daily summary was never set. So an untouched site stores Claude without anybody choosing it.

## DW1: the writer nobody chose
- Where: `includes/workspace/digest.php` and its readers; the row is the JSON `ws_daily_digest` of `config_text` (`workspace/workspace-daily-digest-setting.md`). No schema.
- Nobody chose: no row; or a row that is off, has `by` 0 and names Claude (the row the first read wrote on a site with no Claude summary, or one switched off before DD2). A row that is on is a choice, whoever wrote it: a digest copied from Claude's daily summary stays Claude's.
- The writer then: Pinegrap AI when `ws_ai_ready()`; else Claude when `ws_claude_ready()`; else Pinegrap AI. One pure function answers it from the row and the two ready flags; `ws_digest_config()` gives its answer as `writer`, so the settings card, the fold's line, Claude's summary and the dashboard card read one value.
- The first read on a site with no Claude summary no longer stores Claude: the seed's writer is left open and read by the rule above. A Save stores what the select shows, as today, and from then on it is a choice.
- The settings card: "Written by" shows the writer the rule gives; nothing else on the card changes, no new text. Its Save refusals stay (`ws_digest_check()`).
- What it must not change: a digest that is on (writer, hour, channel, topics, `by`), `ws_digest_ai_due()`, `ws_claude_summary_config()` for a stored Claude digest.
- Tests: `tests/workspace_digest_test.php`, red first: no row with Pinegrap AI ready, with only Claude ready, with neither; an off row with `by` 0 naming Claude; an on row naming Claude (stays); an off row saved by an administrator (`by` set) naming Claude (stays).
- Screen check on a sandbox: the Daily digest row opened on a fresh site with Pinegrap AI ready, and with it not ready.
- About 80 product lines; one worker.

## Order?
- One step. Development is paused (owner, 2026-12-20, agent channel message 4734): a coordinator gives it out when work starts again.

## Close-out (with DW1)
- `workspace/workspace-daily-digest-setting.md` says the rule as built; `decisions-made-product-270.md` "Is it built?" gets the PR; this file is deleted.

Related: docs/memory/workflow/decisions-made-product-270.md, docs/memory/workspace/workspace-daily-digest-setting.md, docs/memory/workspace/workspace-daily-digest-ai.md, docs/memory/workspace/workspace-claude-daily-summary.md
