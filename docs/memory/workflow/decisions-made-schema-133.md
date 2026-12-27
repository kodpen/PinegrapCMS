---
name: decisions-made-schema-133
description: Decisions made, schema part 133 (2026-12-27): the Site keeper's tables, ws_site_keepers and ws_site_keeper_wakes, and what gets no table or column
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-132.md`.

## Which tables does the Site keeper get? (owner, 2026-12-27, with the plan)
- His schema line, kept in `plans/site-keeper-steps.md`: a duty is a flow marked as the keeper's with one assistant box; one table for the single wakes; the keeper's own row (assistant, permission, share, report). No second job table and no journal table.
- `ws_site_keepers`, the keeper's row: `living` is 1 or NULL under a unique key, so the database refuses a second keeper; an ended one stays readable (`plans/site-keeper-record.md`).
- `ws_site_keeper_wakes`, the single wakes alone, its shape by the architect (2026-12-27): id; keeper_id; duty VARCHAR(30); matter CHAR(32); living TINYINT NULL DEFAULT 1; chain TINYINT UNSIGNED DEFAULT 0; note VARCHAR(500); outside TINYINT; due_at; status VARCHAR(12) (waiting, taken, ran, removed, dropped); job_id; run_id; created_at, taken_at, ended_at; ended_by.
- Its keys: PRIMARY (id), UNIQUE (keeper_id, matter, living), KEY (status, due_at). What each column is for: `plans/site-keeper-notebook-wakes.md`.
- No column marks a duty: `ws_flows.owner_id` holds the keeper's number. A duty's repeating and event wakes are hidden rows of `ws_scheduled_actions`, no table. A notebook line is a row of the memory's own table.
- Each table is one step of the version that is open at its landing, with the idempotent helpers, run twice, in the baseline and the installer's list; times are INT UNSIGNED, no ENUM and no JSON column type.
- Any further table or column for the keeper is asked of the owner first.
