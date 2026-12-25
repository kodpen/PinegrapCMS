---
name: decisions-made-schema-91
description: Decisions made, schema part 91 (2026-12-23): contacts gains opt_in_unasked, the mark of a contact that starts not subscribed because nobody was asked
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-90.md`.

## May the open version add a column that tells an unasked contact from a refusal? (owner, 2026-12-23, agent channel poll 400, message 6391)
- Why asked: `contacts.opt_in = 0` meant two things, a given no and a contact nobody asked (`decisions-made-product-239.md`), and no data told them apart. The behaviour the owner chose is in `decisions-made-product-321.md`.
- Owner (2026-12-23): "İşaret eklensin, sorulmamış olan hayır sayılmasın", the option that named a column on the contact.
- Decided: `contacts.opt_in_unasked`, TINYINT(1) NOT NULL DEFAULT 0, with `install_add_column()` in the open version's step and in `baseline.sql`. Rerun twice on a dev database.
- 1 means: this contact's `opt_in = 0` was written by the code where nobody was asked. 0 is everything else.
- Nothing is filled in backwards: a row that is there keeps 0 and counts as a given no, as before.
- No index: the column is read with the contact's own row, beside `opt_in`.
- Before the step has run the code behaves as before (a probe, once a request).

Related: docs/memory/workflow/decisions-made-product-321.md, docs/memory/core/new-contact-keeps-opt-out.md
