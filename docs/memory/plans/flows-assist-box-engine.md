---
name: flows-assist-box-engine
description: Plan flows-assist-box: the box's schema (tables ws_assist_jobs and ws_assist_items, column assist_job_id on ws_ai_requests and ws_ai_changes), its log lines and its modules
---

## Which tables does AB1 add? (owner's yes: `flows-assist-box-rules.md`)
- `ws_assist_jobs`, one row for each run of a box. Ids: `id`, `flow_id`, `run_id`, `step_id` (the `ws_flow_run_steps` row), `node_id` VARCHAR(32), `channel_id` and `message_id` (the work card), `actor_id`.
- Its state: `assistant` VARCHAR(16) written as `ws_ai_requests.agent` is, `mode` VARCHAR(8) `single` or `list`, `status` VARCHAR(16) (`queued`, `running`, `waiting`, `done`, `stopped`, `failed`), `outcome` VARCHAR(16), `trial` TINYINT(1), `error` VARCHAR(255).
- Its texts: `config` MEDIUMTEXT (the box's settings as filled for this run, JSON), `log` MEDIUMTEXT (JSON lines, see below), `summary` TEXT.
- Its counts, each SMALLINT UNSIGNED: `looked`, `skipped`, `proposed`, `applied`, `rejected`, `questions`, `left_over`; `tokens_in` and `tokens_out` INT UNSIGNED.
- Its place in the list: `cursor_from`, `cursor_to` INT UNSIGNED (record ids). Its times: `decide_until`, `created_at`, `started_at`, `finished_at`, `updated_at`.
- Keys: `idx_step (step_id)`, `idx_box (flow_id, node_id, id)`, `idx_status (status, updated_at)`, `idx_message (message_id)`.
- `ws_assist_items`, one row for each record a job looks at or touches: `id`, `job_id`, `flow_id`, `node_id` VARCHAR(32), `position` SMALLINT, `record_type` VARCHAR(20), `record_id`, `title` VARCHAR(255), `status` VARCHAR(16), `content_hash` CHAR(40), `request_id`, `note` VARCHAR(500), `question` TEXT, `answer` VARCHAR(500), `tokens` INT UNSIGNED, `started_at`, `finished_at`.
- Item states: `queued`, `running`, `skipped`, `nothing`, `proposed`, `applied`, `rejected`, `question`, `failed`, `left`.
- Keys: `idx_job (job_id, position)`, `idx_record (flow_id, node_id, record_type, record_id, id)`: the second finds a record's last look by the same box.
- `ws_ai_requests.assist_job_id` and `ws_ai_changes.assist_job_id`, INT UNSIGNED NOT NULL DEFAULT 0, each with `INDEX idx_assist_job (assist_job_id)`.
- One upgrade step of 2026.11.0 with the `install_*` helpers, run twice on a dev database (`release/how-to-add-migration.md`); InnoDB, utf8mb4 as the flow tables. The PR body names the `[SCHEME]` item. The tests that hold the schema without a database are kept green (`release/schema-probe-workspace.md`).

## What is a log line?
- `{t, kind, values, tokens, item}`: the second it happened, one of the kinds below, the values its sentence needs (a title, a count, a reason), the tokens it cost, the item it belongs to. The sentence is made when the log is drawn, in the reader's language: values are kept, never sentences.
- Kinds of Phase 1: `started`, `memory_read`, `record_read`, `skipped`, `proposed`, `refused` (the gate), `question`, `waiting`, `decided`, `stopped`, `failed`, `ended`.
- At most 500 lines and 64 KB a job; past that the oldest `record_read` and `skipped` lines of finished items fold into one line with a count.

## Where does the code live?
- `includes/workspace/flow_assist_box.php` (AB2): the box as `flow_ai_box.php` is for `ai`: its constants, `ws_step_assist_normalize()`, `_problems()`, `_outcomes()`, `_outputs()`, `_check()`, the wait key `assist:<job id>`, `_recheck()`.
- `includes/workspace/assist_jobs.php` (AB3): job and item rows, the brief, the gate, starting and settling. `includes/workspace/assist_list.php` (AB4): sources, filters, cursor, hash. `includes/workspace/assist_card.php` (AB5): the card's data and markup.
- The assistant's turns run in today's loop (`ws_ai_step()` in `ai.php`, the same for a model assistant), told apart by `assist_job_id` the way a task run is by `task_id`: its own context, tool list and settlement. `ai.php` gets the branches only; what they call lives in the modules above.
- A memory file's `module:` line takes `includes/fn/` modules only; these are named in the text of `workspace/workspace-flows-assist-*.md`.
