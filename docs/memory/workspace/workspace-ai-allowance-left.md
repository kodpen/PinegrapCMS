---
name: workspace-ai-allowance-left
description: read_ai_allowance and GET /workspace/ai-allowance (parity PP21): how much of the day's AI tokens is left; the answers, who is offered it, when the gateway is asked, the times in the site's clock
---

## What does a person ask, and what do they hear?
- "Bugün ne kadar AI hakkım kaldı?" in their own talk or a channel: the share left first ("62 %"), then the tokens left of the daily limit and when it renews; that every site of the licence shares it and that the answer being written is not counted yet. No money, no guess of how many questions are left.
- Owner (2026-12-22): a person asks and hears the real figure. Before, the assistant had no tool for it. Built as step PP21 of the plan pinegrap-ai-claude-parity.

## Where does the figure come from?
- `includes/workspace/ai_allowance.php`: `ws_ai_quota_refresh()`, then `ws_ai_allowance_told(pg_ai_quota(), time())` over `pg_ai_quota_view()`, the licence card's own figure. The gateway is asked only when the kept figure is older than `PG_AI_QUOTA_TTL`; the counter's rules: `workspace-ai-token-counter.md`.
- `ws_ai_allowance_figures()` (pure): used, limit, left, percent_left, resets_at, checked; null while not known.

## Which answers are there?
- A figure; no daily limit (`limit` 0: only the tokens used); not known (`known` false: said so, never guessed).
- Used up is said before the model is asked (`ws_talk_ai_spent()`, `workspace-ai-allowance-refusal.md`), so the tool has no words of its own for it.
- Still due after the refresh (the gateway did not answer): the last figure known, with the time it was read. When the day has ended since, `known` is false: the licence card counts 0 then (`pg_ai_quota_view()`), but other sites may have used the new day's tokens, so the assistant tells no share.

## Who is offered it?
- `ws_ai_allowance_allowed()` (pure): a member of the panel, a request of a channel or a talk, Pinegrap AI itself, a site with a subscription key; that is whom the account menu's licence card is shown to. Asked again when the tool runs.
- Never a task, a note, the Studio, a flow's job, an MCP server's alias, a model assistant (its tokens are not the licence's) or the visitor assistant.
- Tool group `allowance` of `ws_ai_tool_groups()`, by its words (hak, kota, limit, token, kredi, kalan, allowance, quota, left).
- Its row in a talk's work list: "Read today's AI allowance".

## What does Claude read?
- `GET /workspace/ai-allowance` (`workspace.ai_allowance.get`, `api_ai_allowance.php`, scope `workspace:read`, MCP too): `known` and the same figures, `resets_at` and `counted_at` as moments; every figure null while `known` is false. Refreshed as the tool does. Family `ai_allowance` of `ws_ai_parity()`.

## How are the allowance's times written?
- By the site's date order and clock (`ui/short-dates-site-order.md`), where a 12-hour site read "16:00" and "24.12.2026" before: when the day's and the month's allowance renews, "Next try" under a waiting request (`ws_time_label()`: with the day when it is not today), "Starts again at" on the licence card, and on the Pinegrap AI settings row "Valid until" and "Requests wait until".
- `ws_ai_moment_line()` ("Now: …") is told to the model and keeps its own form.

## Tests?
- `tests/workspace_ai_allowance_left_test.php`: each answer, a day that has ended, a fresh figure asking nobody, whom it is offered to, its words, both clocks.

Related: workspace-ai-token-counter.md, workspace-ai-allowance-refusal.md, workspace-ai-step-size.md
