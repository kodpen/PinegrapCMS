---
name: decisions-made-schema-77
description: Decisions made, schema part 77 (2026-12-19): marketplace_categories gets one column for the moment a category's attributes were read, so "read, none" differs from "not read yet" (poll 318)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-76.md`.

## Does a marketplace category record that its attributes were read? (owner, 2026-12-19, agent channel poll 318, channel message 4317)
- Asked for #16659. A category whose marketplace attribute list comes back empty caches no row in `marketplace_category_attributes`, so its cards stay "Attributes not read yet" under "Answers needed" for ever and the same empty answer is asked of the marketplace at every listing (`commerce/marketplace-listing-view-hunt.md`).
- Owner (2026-12-19): "Sütun eklensin". Not chosen: no change. A marker row in the cache table was not offered: every reader of the attributes would have to skip it.
- Decided: `marketplace_categories` gets one column holding the moment the attributes were read, by one migration step of the open version with the `install_add_column()` family, safe to run twice. Its name and type follow the table's other time columns.
- Running sites: the column starts empty and fills at the next read; no row is deleted or rewritten.
- The architect's, not his (channel message 4344, the answer under the poll): the column fills also when the list is empty; "Attributes not read yet" and "Answers needed" read it; when it is cleared for a changed or refreshed category is settled in the step and written into its memory file.

Related: docs/memory/commerce/marketplace-listing-view-hunt.md
