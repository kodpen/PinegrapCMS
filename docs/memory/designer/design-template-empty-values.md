---
name: design-template-empty-values
description: Design template record pages and lists: an empty detail takes its label and its "·" separator with it: row, link, badge and separator patterns, and their test
---

## What does a record page show for a field left empty?
- Nothing: the label goes with the value. 41 `$detail` helpers of the shipped templates printed the label alone, as did the Architecture project facts, the Bikeshop and Planetarium facts and the Recruitment consultant line (#18536; Events price and Library shelf mark: #18604).

## How is a row written?
- `$el('div', 'row mx-0 px-0 pg-hide-if-empty', …)` around the `dt` and the `dd`, and `pg-field-value` on the element that holds the value (`widget-hide-if-empty.md`). Without `pg-field-value` the label itself counts as content and the box stays.
- A link or a file: a link counts as content even with no address, so a hidden `$span($sample, 'pg-field-value d-none', lang('Value'), $bind('<field>'))` stands before it.
- Two values with a "·" between them (Gallery viewing time, Photo time of day, the date of a Magazine or News story, the optional name after a staff list's title): a `$span`-level box `$el('span', 'pg-hide-if-empty', …)` holds the dot and the optional value, the value with `pg-field-value`. A dot alone counts as content, so without the box it stays (#18766).
- A value made of several nodes (a name) carries no mark and stays; its fields are required.
- A badge with a border or an icon carries `pg-hide-if-empty` itself.
- A heading over pictures (Gallery, "In the artist's studio"): one box around both, the pictures' holder is the `pg-field-value`.
- Never in an e-mail page: `d-none` has no rule there, so the hidden value would be read.

## How is it tested?
- `tests/design_template_empty_values_test.php` draws every `form_item_view` tree once per optional field of its form with that field empty, and fails on a label whose next element is empty. For lists, record pages and e-mails it also fails on a line that begins or ends with "·"; a list that filters on a date is left out, as it holds no empty one. A new template is covered by itself.

## What about product and event starters?
- `catalog_item_view` and `calendar_event_view` widgets of the templates take the editor's starter tree (`_buildStarterTree()`), so a row there is corrected in `style_designer.src.js`, not in the template.

Related: docs/memory/designer/widget-hide-if-empty.md, docs/memory/designer/design-templates-services-hunt.md
