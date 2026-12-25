---
name: workspace-change-measures
description: A product's weight and sizes in the Workspace's record changes: the unit taken beside the figure ("300 g"), a bare figure stays pounds and inches, cards and drawers in the site's Units
---

## What unit does a weight or size of a change take?
- The one written beside the figure: "300 g", "0,3 kg", "8 oz", "30 cm", "12 in" (mg, g, kg, oz, lb; mm, cm, m, in, ft; either decimal separator, no thousands grouping). `ws_change_value()` turns it into the pounds or inches the column keeps, four places (`pg_measure_with_unit()`, `commerce/measure-units-helpers.md`).
- A bare figure is pounds or inches, as every application sends it (`api/api-measure-units.md`). A figure with a unit of the wrong kind ("5 cm" as a weight) is refused with a sentence that shows the form.
- Marked by `ws_change_measures_marked()` at the end of `ws_change_types()`: a decimal field named weight, length, width or height of any kind of change. A new kind with such a field needs nothing more.
- Helpers: `includes/workspace/change_measures.php`.

## What does Pinegrap AI do with "300 g"?
- Its guide names the unit form, the site's Units and what `read_record` gives; `read_record` also answers `weight_shown` in the site's Units.
- A bare figure that is not zero is sent back to it (`ws_change_measures_unsaid()`) in `propose_change`, `propose_bulk_change` and a job's new product: it may be in any unit. Applications and Claude over the API are not refused; their texts name the unit, `change-types` gives `limit.unit`.

## What does a person see?
- Card, "Compare", change list, decision, log line, bulk rows and summary: the value with its unit in the site's Units, the figure Edit Product's box shows (`ws_change_show()`, `pg_measure_text()`). What is stored in `ws_ai_changes.fields` stays the bare pounds or inches, so a card kept before the change reads right and Undo writes the exact figure back.
- The boxes of the record drawer, of a new product and of a card's drawer: labelled "Weight (kg)", filled and read in the site's Units; a pasted product list's Weight column too. The drawer's stale check compares what the box shows, because kilograms hold fewer places than the stored pounds.
- The change box and conditions of scheduled actions and flows: labelled with pounds and inches, whatever the site's Units, because a saved one holds a bare figure that must keep its meaning; "300 g" may be written in a flow's change box.

## Why?
- Issue #19775: a 0.3 meant as kilograms was written as 0.3 lb (136 g) and shipping was priced on it; the card printed "Weight 0.3".

Test: `tests/workspace_change_measures_test.php`.
