---
name: decisions-made-schema-123
description: Decisions made, schema part 123 (2026-12-26, owner poll 548): product_attribute_options.meaning_value, the fixed value an option stands for outside the shop
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-122.md`.

## Where is the fixed value of an option kept? (owner, 2026-12-26, agent channel poll 548, message 8934)
- The owner chose that the shop ties each option of a gender or age group attribute to a fixed value (`decisions-made-product-392.md`); the choice named one small column on the options, a schema step before the release.
- `product_attribute_options.meaning_value` VARCHAR(24) NOT NULL DEFAULT '' (ASCII): in the table's CREATE and by `install_add_column()` where the table stands, one step of the open version, run twice.
- Empty means "not tied": the label decides, as before the column. The values an attribute's meaning allows are held in code, beside the meanings; no reader compares a literal.
- It joins the columns of poll 519, which `plans/product-attribute-kinds-rules.md` lists without it: every copy that names an option's columns carries it.

Related: docs/memory/workflow/decisions-made-product-392.md, docs/memory/plans/product-attribute-kinds-rules.md
