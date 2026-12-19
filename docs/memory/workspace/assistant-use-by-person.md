---
name: assistant-use-by-person
description: "Use by person" in Site Settings › Assistants and agents: who sees it, the periods, the one query and its index, the table, the switch saved at once, figures only
---

## Where is it?
- Site Settings › Assistants and agents, the folded row "Use by person" after Workspace agents (`ws-use` in `ws_assistants_fold_order()`). Drawn for the Administrator role only (`ws_assistant_use_may()`); it needs `ws_ai_requests` (`ws_ai_schema_ready()`).
- Code: `includes/workspace/assistant_use.php`; action `assistant_use_by_person` in `includes/panel/assistant_use.php` (#15610).

## What does it cost shut?
- Nothing: the card is drawn empty. Its script asks api.php `assistant_use_by_person` (token; general gate, then Administrators only) the first time the row is open and on each period change.

## What does it show?
- A segment "Last 7 days", "Last 30 days" (first chosen), "This month" (from the month's first midnight), and "Find a person", which filters in the browser.
- Look A's embedded table: Person (picture, name), Requests, Tokens, Share (64 px bar of 4 px and `lang('{var:1}%')`), Last question (`ws_seen_ago_words()`, "Never asked"), "May use assistants". First row "Total · N people", its title says applications and flows are left out. 25 people, then "Show more".
- Every team member, and a person who left while the period holds a request of theirs ("Left the team", no switch). Order: tokens, then requests, then name. Shares are whole percents adding up to 100 (largest remainders, `ws_assistant_use_shares()`).
- No request at all in the period: "Nobody asked an assistant in this period." in place of the table. Under 768 px the table keeps Person, Requests and Tokens; share, last question and switch fold under the name.

## Where do the figures come from?
- One query, `ws_assistant_use_sql()`: `ws_ai_requests` grouped by `requested_by` (> 0), `created_at` in the period, tokens `tokens_in + tokens_out`. A flow's assistant job (`assist_job_id > 0`) is left out.
- All six statuses are named in `status IN (…)` with `USE INDEX (idx_status)`, so the period is six ranges of the existing `(status, created_at)`; no index was added. Without the hint MariaDB 10.11 scanned the whole table.
- Names and pictures from `ws_people()`; the switches from one query of the team's user rows passed to `ws_user_may_use_assistants()`.

## What is never in the answer?
- Owner (2026-12-14): figures only, never a talk's text. `ws_assistant_use_answer()` names every key: period, bounds, total, and for a person id, name, avatar, requests, tokens, cached, share, last_at, last, left, on. No line, question's words, channel or place.

## How is the switch saved?
- At once, by the same action with `person` and `on`; an answer of a period no longer chosen is not drawn (`assistant-use-hunt.md`). `ws_assistant_use_set()` writes `user.use_assistants` through `pg_user_permission_assistants_sql('set', …)`, the SQL Edit User's save uses (`core/assistant-right.md`), audited as an update of the user. Team members only.

## What is the largest context field?
- "Largest context a person may set" under the table, saved with the pane's Save (hidden `ws_use_card`, field `ws_talk_max_tokens`, `workspace_assistants.save.php`), Administrators only, written only when it changed, with a Site Log line.
- Kept in `config_text` as `ws_talk_max_tokens` (`pg_config_text()`; '' = each assistant's own ceiling), as the `config` row takes no new column (`data/config-table-no-varchar.md`), so no migration step. A `config` column (schema decision 73) is refused by `tests/innodb_test.php`.
- Empty or 0 clears it; otherwise 1,000 (`WS_TALK_LIMIT_MIN`) to 10,000,000 tokens (`ws_assistant_use_cap_input()`). Separators only between groups of three digits (`assistant-use-hunt.md`).
- `ws_talk_site_cap()` (`assistant_talk_told.php`) reads it; `ws_talk_limit_of()` and `ws_talk_limit_set()` pass it to `ws_talk_limit_view()` as `$site_cap`, so a person's "/autocompact" is cut to it.

Test: `tests/assistant_use_by_person_test.php`.
