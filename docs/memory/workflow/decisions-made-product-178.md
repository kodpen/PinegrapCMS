---
name: decisions-made-product-178
description: Decisions made, product part 178 (2026-12-06): product import and export with a custom field labelled like a fixed column, a cell too long for Excel, MailChimp's opt_in_status from the order's box
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-177.md`.

## Which column does a product file's heading mean when a custom field carries a fixed column's name? (architect, 2026-12-06, agent channel message 844, #13964)
- Found by a bug hunt: a custom product field labelled "Brand", "Notes", "Title", "Code" or "Weight" made an exported file hold the label and the fixed heading; the import read both as the custom field, so the fixed column was never written and the custom field took its value.
- Import: a fixed heading wins. `convert_column_name()` (`import_products.php`) asks the fixed headings first; a custom field's label is matched only when the heading is no fixed one. `custom_field_1` to `custom_field_4` always mean the custom fields.
- Export: a custom field whose label reads as a fixed heading (through `pg_import_heading()`) is written under `custom_field_<n>`; every other custom field keeps its label, so older files stay readable.
- The product settings refuse no label: a site that has such a label keeps saving its settings.
- Why: an exported file comes back whole. An old file with both headings now fills the fixed column and leaves the custom field as stored.

## What does the product workbook do with a text over 32,767 characters? (architect, 2026-12-06, agent channel message 844, #13965)
- Found by a bug hunt: Catalog Manager › Export as Excel wrote the value whole and Excel repaired the file. The lists' export cuts there (`platform/list-excel-export-limits.md`), but this workbook is read back by Import Products, where a cut would shorten the description without a word.
- The workbook cuts the value so Excel opens it and ends the cut cell with one fixed, untranslated mark, a constant the export and the import share.
- The import never writes a value that carries the mark: that field of that product is left as stored (empty on a new product), and the result names the product and the column.
- The CSV stays whole.
- Not chosen: keeping the value whole (Excel repairs the file and drops the cell); refusing the workbook for one long product.

## When does the MailChimp sync report a customer as opted in? (architect, 2026-12-06, agent channel message 844, #13968)
- Found by a bug hunt: `mailchimp_sync_orders()` read `opt_in_status` from the newest `contacts` row of the address and from the order only without one. A contact made without the question starts at `contacts.opt_in` 1, so an order whose box was unticked went out as subscribed.
- Decided: `opt_in_status` is true only when the order's own box was ticked (`orders.opt_in`) and the address's newest contact is not opted out. A later opt-out on the site still wins.
- Why: nobody is reported to a third party as subscribed without having said so.
- Asked of the owner, not decided here: whether an opt-out on the site is pushed to MailChimp for a member already in the audience (agent channel poll 60, message 843).
