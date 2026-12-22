---
name: decisions-made-schema-81
description: Decisions made, schema part 81 (2026-12-22): an index on erp_invoices.parent_invoice_id, for the reads that look for an invoice's returns and corrections
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-80.md`.

## Does erp_invoices get an index on parent_invoice_id? (owner, 2026-12-22, agent channel poll, message 5343, #17942)
- Before: the reads that look for the documents made from an invoice (its returns, its corrections) searched `erp_invoices` by `parent_invoice_id` with no index, so each walked the whole table; on an account with many invoices the invoice page and the lists slowed with the table.
- Asked with two choices: add the index, or add none and only merge the reads into fewer queries. Owner (2026-12-22): "Dizin eklensin".
- Decided: one index that starts with `parent_invoice_id`: the column alone, or a narrow composite the worker's measurement shows the reads use. No column, no table, no other index.
- Shape: a step of its own in the open version with `install_add_index()`, guarded so a second run adds nothing; run twice on a development database before the PR is ready.
- Not chosen: no index. The merged reads are still welcome in the same PR where they are small, but they do not stand in for the index.

Related: docs/memory/workflow/decisions-made-schema-80.md, docs/memory/erp/README.md
