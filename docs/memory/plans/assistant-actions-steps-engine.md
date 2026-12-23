---
name: assistant-actions-steps-engine
description: Plan assistant-actions, steps AA1-AA3: several new records in one answer, no answer naming a card that is not there, the parity register both ways and over MCP, no raw tag
---

## AA1 (M): several new records in one answer
- First act: ask a sandbox's Pinegrap AI "give three people a task each" and write in the PR why no card is drawn (`assistant-actions-census.md`).
- `propose_change` keys each new record on its own (today `type:create:new` in `includes/workspace/ai.php`), so three new tasks are three changes; the same for `propose_task`. The limit of ten changes an answer stays.
- A new record of one answer may be named by a later change of the same answer (a task and a note on it): the tool's result gives a handle, and the applying resolves it once the record exists.
- The answer's text is checked against what is stored: when no card is kept, the model is told once before it answers; an answer never says cards stand below when none does. A test for the pure part.

## AA2 (M): the register both ways and over MCP
- `ws_ai_parity()` (`includes/workspace/ai_parity.php`) and `tests/workspace_ai_parity_test.php`, no product behaviour.
- Each Pinegrap AI tool and each kind of `ws_change_types()` names the route or MCP tool that gives Claude the same, or `left_out:<memory file>`.
- Each write route names whether it is an MCP tool; a route kept off MCP names its reason from `api/api-mcp-no-tool-routes.md` (`notes.delete`, `tasks.notes.*` and `board_imports.*` have none written).
- The eight families that only say "partial" get their write routes listed one by one: catalogue, orders, customers, offers, ERP, pages, forms, calendars; and the writes of messages and channels (`workspace.messages.mark`, `.item_task`, `workspace.approvals.create`).
- A last list, by hand: the Workspace screen's own actions (the `ws_*` cases of `includes/workspace/actions.php`) that no kind and no route reaches, each with a row.
- The test fails when a tool, a kind or a write route has no row. The rows marked owed are AA21's input.
- The kinds `propose_change` and `workspace.changes.propose` are told come from `ws_change_types()` itself: today the route's text leaves `product_attribute` out.

## AA3 (S): what an answer shows
- No raw tag: `<#product_attribute:5>` stood in an answer. Every tag type a tool hands out has a label (`ws_message_ref_label()` and its family), or the tool hands out the name; a test walks the kinds.
- The leave card closes when nothing is left to decide: it stayed open after "Apply all".
- After "Apply all" on an answer that said more steps follow, the job goes on by itself under "For this job", and offers "Go on" otherwise (`workspace/assistant-job-leave.md`); it never asks the person to write again.
- A card of a kind with rows (a variant set, a bulk) shows them under "Compare".

## What do the three share?
- Screen check on a sandbox for AA1 and AA3 (the talk's cards); AA2 needs none.
- Memory: `workspace/assistant-job-leave.md`, `workspace/pinegrap-ai-parity-writes.md` and a new file for the register's two-way rows.

Related: docs/memory/plans/assistant-actions.md, docs/memory/plans/assistant-actions-census.md
