---
name: decisions-made-schema-71
description: Decisions list, schema part 71 (2026-12-15): a table for the values of a flow's variables; no table for saved views of a data table
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-70.md`.

## Where are the values of a flow's variables kept? (owner, 2026-12-15, agent channel poll message 2452)
- In a table of their own. He chose "Tablo açılsın"; not chosen: one JSON column on the flow's row (two runs writing at once could lose a count), flow variables out of the plan.
- One row a variable: the flow, the name, the kind (number or text), the value, when it last changed and who changed it; twenty a flow at most. Created by a 2026.11.0 migration step with the idempotent helpers. Table and column names and types are the PR's own call.
- Add and Subtract are one UPDATE on the row, so two runs at once both count.
- A further column or table for this is asked again. Built in #15617 as `ws_flow_variables` (step 11.0.328, `workspace/workspace-flows-variables.md`).

## Do a data table's saved views get a table? (owner, 2026-12-15, agent channel poll message 2460)
- No. He chose "Tablo açılmasın"; not chosen: a table for them.
- Saved views are not built. The Calendar and Gallery views still come as views of the screen; the filter, the sort and the column a view reads are chosen at each opening and carried in the address (`workspace/workflow-tables-overview.md`).
- A place for saved views elsewhere (a column, a setting, a JSON key) is the same question and is asked again, never taken as an implementation choice.
