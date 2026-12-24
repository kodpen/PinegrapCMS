---
name: products-sheet-units
description: Products export and import: the weight, length, width and height headings name their unit ("Weight (kg)"), a bare heading means pounds and inches (#19892)
module: ecommerce
---

## Which unit does a products sheet hold?
- The one its heading names. The export writes the four columns in the site's Units choice and names the unit in the heading; the import reads it back, and a heading without a unit means pounds and inches, as it did in every older file.
- Symptom fixed (#19892): on a site in kilograms and centimetres the export wrote 2.7558 for 1.25 kg and the import stored a typed 1.25 as pounds, with no unit named anywhere.

Related: docs/memory/commerce/measure-units-helpers.md, docs/memory/core/export-import-columns.md
