---
name: pinegrap-ai-claude-parity-steps-8
description: Step PP21 of the plan pinegrap-ai-claude-parity: the assistant says how much of the day's AI tokens is left (the licence's counter), read from the figure the site keeps
---

Plan: `pinegrap-ai-claude-parity.md`.

## What is asked?
- Owner (2026-12-22): both are added: a person asks "bugün ne kadar AI hakkım kaldı?" and hears the real figure; when Pinegrap AI cannot do a thing, the person can have it reported to Kodpen.
- Nothing is missing on ai.pinegrap.com: the tool reads the counter the site already keeps. The report is PP22 (`pinegrap-ai-claude-parity-steps-9.md`).

## What does PP21 change?
- A read tool `read_ai_allowance` in a file of its own, one registering line in `ai.php`, and a tool group whose words are those of the question (hak, kota, limit, token, kredi, kalan, allowance, quota, left).
- It calls `ws_ai_quota_refresh()`, then answers from `pg_ai_quota_view(pg_ai_quota(), time())`: used, limit, left, percent, when it renews in the site's time zone. The counter's rules stay in `workspace/workspace-ai-token-counter.md`.
- The four answers: a figure; no daily limit (`limit` 0); not known yet (`null`: said so, never guessed); used up is already said before the model is asked (`ws_talk_ai_spent()`), so the tool does not repeat it.
- The words: the share left first ("Bugünkü hakkın %62'si duruyor"), then the tokens and the renewal time. It says that all sites of the licence share it and that the answer being written is not counted yet. No money, and no guess of how many questions are left.
- Offered in the person's own talk and in a channel, to the people the account menu's licence card is shown to and to nobody else; never in the visitor assistant.
- Claude's half: the same four fields as a read route of the Workspace family, in `ws_ai_parity()` as read by both.
- Tests: the four answers, a day that has ended since, and no call to the gateway for a figure younger than `PG_AI_QUOTA_TTL`. About 250 lines.

## What is not built?
- No figure of what a licence spends in money: that is Kodpen's own.
