---
name: decisions-made-product-279
description: Decisions made, product part 279 (2026-12-22): the panel's Ctrl+K box on the Workspace's search window; a flow copies a form's answers into a Data table and the copy follows the submission's end
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-278.md`.

## Does the panel's Ctrl+K box become the Workspace's search window? (owner, 2026-12-22, agent channel poll, message 5194)
- Before: two builds. The panel's box (`#SearchBox`, `backend.src.js`) and the Workspace's window (`workspace_palette.js`) each had its own dialog, keys and list (`ui/search-boxes-merge-census.md`).
- Asked with two choices: the panel's box looks and works as the Workspace's window (arrow keys, Enter opens the first line, each line names its kind), or only what is behind the two is merged and both look as today. Owner: "Evet, tek pencere".
- Decided: one window. In the panel, screens and settings stay the first group, under them the best matches as one list; the last search is kept. The Workspace's window also finds screens and settings, as its last group.
- Nothing a person may find changes with it: the scope of each record kind is the step SM2's (`plans/features-merged.md`).
- Steps: SM4 and SM5 of `plans/features-merged.md`.

## May a flow copy a form's answers into a Data table? (owner, 2026-12-22, agent channel poll, message 5195)
- Before: a flow ("A form is submitted", then "Add a row to a table") could put only a link to the submission into a row; "Read a record" gave the text answers as one text (`workspace/submissions-data-tables-merge-census-2.md`).
- The catch named in the question: a copied name or phone would outlive the form's retention rule, and an erasure empties only person and record link cells.
- Asked with three choices: yes, and the copied row follows the submission's end; yes, with a warning only when the flow is made; no. Owner: "Evet, silme ve saklama satırı da kapsasın".
- Decided: a flow may copy a form's answers into a Data table, a column an answer. The copied row carries the submission's link. When the submission is deleted by its retention rule or by an erasure, the row that carries its link is deleted too.
- No schema change: the link cell the row already has is what ties them.
- A row a person typed, or one whose link cell was emptied by hand, is the team's and stays.
- Steps: FD4, FD5 and FD6 of `plans/features-merged.md`.

Related: docs/memory/ui/search-boxes-merge-proposal.md, docs/memory/workspace/submissions-data-tables-merge-census-2.md
