---
name: agent-reach
description: Plan (owner 2026-12-10): Pinegrap AI and the model assistants read what the API already serves and they cannot reach: mail, report figures, notes, Data rows, comments, other channels; steps AR1-AR7
priority: 6
---

## What is asked?
- Owner (2026-12-10, said to the architect directly), after Pinegrap AI could not see an e-mail: "pinegrap ai ve diğer ajanlar için genişletmeleri yazalım geliştirmeye girsin … eposta kutusu gibi unutulmuş api mcp ajan uçları varsa onları da geliştirelim."

## What is there already?
- The API and MCP serve almost all of it: mail conversations (`workspace/mail-api.md`), 17 `/reports/*` routes, notes, Data rows, comments, campaigns, flow runs, approvals, the inbox. An application such as Claude reaches them with its scopes.
- Pinegrap AI reads only the record kinds of `ws_ref_types()` (`includes/workspace/refs.php`) and its own tools (`ws_ai_tool_names()`, `ws_ai_tools()`, `ws_ai_tool_run()` in `includes/workspace/ai.php`): the asking channel, a task, records by word, a flow's definition. Mail reaches it only as the last cards of the asking channel.
- Its key already holds every group's read scope but account, key codes, gift cards, site log, system, users and privacy (`api/scopes.php`; `workspace/workspace-assistant-keys.md`): no step adds a scope.
- No schema. A step that finds it needs a table or a column stops and asks the architect.

## What binds every step?
- A tool answers only what the asking person may read, checked with the function the API route uses, and for channel content `ws_ai_channel_allowed()` too: a channel closed to Pinegrap AI stays closed (`workflow/decisions-made-workspace-9.md`).
- Reading only. An assistant never sends an e-mail: it offers a draft (`workspace/mail-decisions.md`). What a card decides stays with a person (`api/api-mcp-no-tool-routes.md`).
- Text from outside (a mail, a comment, a guest's line) goes in as data through `pg_ai_data_block()`, never as a request (`workspace/workspace-outside-caution.md`).
- The model assistants take the same list; a step that finds they do not says so in its PR.

## Which steps?
Each waits for the one before it: they share `includes/workspace/ai.php`.

- AR1 (M) Mail: `list_mail` and `read_mail_conversation`.

- AR2 (M) Figures: `read_report`.

- AR3 (M) Notes and Data rows as record kinds.

- AR4 (M) Comments, campaigns, returns and subscriptions as record kinds.

- AR5 (M) Across the Workspace: `search_messages`, tasks by filter, the calendar by date.

- AR6 (S) What waits and what ran: `read_flow_runs`, `list_waiting`.

- AR7 (S) The API's own gaps: a poll's result, four reads without a tool, redirects.

What each changes: `agent-reach-steps.md`.

## What waits for the owner?
- Nothing holds a step. AR1 reports to the architect, and changes no text, if the Privacy Centre names what Pinegrap AI reads: e-mail text then goes to the site's model when a person asks, as the new-mail suggestion already sends it (`workspace/mail-triage.md`).

## What is not built?
- Mailbox management over the API: a box's settings hold a mail account's password; they stay on Site Settings › Mailboxes until he opens it.
- The tools inside a flow's "Complete with an assistant" job: its record kinds follow AR3 and AR4 by area; `list_mail` and `read_report` in a job come after this plan.
- A daily digest and a question box on every panel screen: plans of their own, `assistant-daily-digest` and `panel-ask-assistant` (the second after the launch). Work an assistant runs by itself: kept out by the owner (2026-12-10).

## Close-out
- The architect deletes this file and its steps file once the steps have landed and checks `workspace/` (a file `workspace-ai-reading-tools.md` written by AR1 and kept by each step) against them.
