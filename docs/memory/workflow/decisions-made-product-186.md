---
name: decisions-made-product-186
description: Decisions made, product part 186 (2026-12-08): every panel list exports its view to Excel (shown columns, filter, sort, selection); the export is built first, the import is its own plan after it
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-185.md`.

## Is a list's view exported to Excel, and is it imported back? (owner, 2026-12-08, agent channel poll 78, message 1093)
- Owner (agent channel message 1083): a customer asked him for the product list as a table. The CSV had to be converted and held product details he did not want to send. He asked for an Excel export on orders, pages, forms, products, contacts, accounts and the other lists, following the filters and the sort: "Mesela stun gizlenmişse o stun Excel e girmez."
- On the import, his words: "İçe aktarma tartışmalı … sorun yaratmaz dersen içe aktarma çok değerli olur. Plan iyi yazılmalı yoksa işçiler düşük kalitede yapar ve tespit etmek zor olur ileride veri kaybı sonrası fark ederiz iyi olmaz."
- The architect's answer: one export in the list driver, so every list gets it at once: the shown columns in their order, the current filter, search and sort, the selected rows or the whole list, built by the server with the user's rights. The CSV and today's full-column exports stay.
- Asked: the export first and the import as its own plan after it (proposed); both in one plan; or the export only.
- Owner: "Önce dışa aktarma, sonra içe aktarma".
- Decided: the view export is built first (`plans/list-view-excel-export.md`). The import gets its own plan once the export has landed and been used.
- The rules the architect gave for that import, to be asked again in its plan, not decided here: it only updates records, never adds or deletes; it writes only fields quick edit can change, through quick edit's own checks and rights; it shows a preview before it writes; a record changed on the site since the export is skipped and named.
- For running sites: nothing existing changes; a list gains one button.

Related: docs/memory/plans/list-view-excel-export.md, docs/memory/platform/list-excel-export.md, docs/memory/ui/list-table-overview.md
