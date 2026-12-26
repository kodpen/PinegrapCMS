---
name: workspace-ai-flow-runs-waiting
description: Pinegrap AI's read_flow_runs (a flow's last runs, the failed box and its sentence) and list_waiting (open approvals, agent questions, unread inbox lines; read only) (agent-reach AR6)
---

## Where are they? (PR AR6)
- `includes/workspace/runs_ai.php` (prefix `ws_runs_ai_`), loaded through `ai_tool_files.php`. Both are in `ws_ai_tool_names()`, offered by `ws_ai_tools()` and run by `ws_ai_tool_run()`, which asks the gate again; model assistants take the same list.
- Offered to a person's request (also on a task or a note) while Pinegrap AI's key holds `workspace:read`, the scope of the flow run, approval and inbox routes (`ws_runs_ai_base_offered()`). Never to an MCP server's alias; a flow's job reads flow runs, not what waits (`workspace-flows-assist-reading.md`). `read_flow_runs` also needs flows (`ws_flows_ready()`) and `ws_can_schedule()` for the asker, as `read_flow` does.

## What does read_flow_runs answer?
- `flow` is the id (`12`, `#12`) or the whole name among `ws_flows_list()`; a word of the name is `read_flow`'s search. Several flows of one name: an error. View access through `ws_flow_for()`; a binned flow is no flow.
- Runs through `ws_flow_runs_list()` with each run's own access, as `GET /workspace/flows/{id}/runs`; a run started in a channel closed to Pinegrap AI or to the answering model assistant is passed over (`ws_runs_ai_run_reached()`). Newest first, 10 by default, at most 30 (`WS_RUNS_AI_MAX`).
- A run: id, status and its word, started and finished (`Y-m-d H:i`), boxes run, channel tag, the run's sentence (`ws_flow_runs_results()`), and for a failed run `failed_box`: the first failed box's name, kind and sentence as the run screen shows it to the asker (`ws_step_result_shown()`, `ws_flow_text_with_reason()`: who may not change the flow gets the plain word). Sentences cut at 300 characters (`WS_RUNS_AI_TEXT`).
- Nothing is tried again, skipped or stopped; the note tells the model a person does that on the run's screen.

## What does list_waiting answer?
- `approvals`: `ws_approvals_waiting()` (open requests waiting for the asker's answer). `questions`: `ws_agent_questions_for()` (agent questions asked of them). `inbox`: their unread `ws_inbox` lines through `ws_inbox_visible_rows()` and `ws_inbox_describe()`. `limit` is the most of each, 10 by default, at most 30. Approvals and agent questions are read up to 60 each (`WS_RUNS_AI_WAITING_MAX * 2`) before the channel gate below drops some.
- Each entry's channel, and an inbox line's task's channel, passes `ws_runs_ai_channel_reached()`: read by the asker, open to Pinegrap AI and the answering assistant, not a box's own room, never a direct message (an application key never reads those lines, as `GET /workspace/inbox`). A plan reminder says only that one came.
- Read only: nothing is approved, answered or marked read.

## Tests?
- `tests/workspace_ai_runs_tools_test.php` (named, gates, flow reach, failed box shown, waiting reach, read only, not a channel tool). No run against a database or a model.

Related: workspace-ai-reading-tools.md, workspace-flows-api-supervising.md
