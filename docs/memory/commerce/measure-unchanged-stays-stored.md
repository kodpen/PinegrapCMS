---
name: measure-unchanged-stays-stored
description: A weight or size box nobody changed keeps the stored pounds and inches to the last place on a metric site; how the product screen, the quick edits and the containers tell an unchanged box
module: measure_units
---

## Why did a save move a weight nobody touched?
- The columns keep four places of pounds and inches, finer than the four places of kilograms and three of centimetres the boxes show. 45.0000 lb is shown as 20.4117 kg and read back as 45.0001 lb, and the audit trail said the weight changed (#20082).

## How is an unchanged box told now?
- By what the box opened with, never by the converted figure: `pg_measure_unchanged($typed, $shown)` reads both with `pg_pb_decimal_from_input()`, so "20,4117" is "20.4117". A box emptied over a shown figure is a change. It is the one comparison all doors use.
- An unchanged figure is not written, so what another person or a feed stored meanwhile stays too. A changed one is converted by the site's Units choice as before and comes back as typed.

## What does each screen send?
- Edit Product and Edit Container post the stored figure each box opened with (`weight_was`, `length_was`, `width_was`, `height_was`) and the units it was shown in (`measures_metric_was`). `pg_measure_posted_unchanged()` works out what the box showed from the two, so a session that expired or a Units choice changed while the screen was open makes no difference.
- `pg_pb_drop_unchanged_columns()` leaves the product's column out of the row, `pg_container_form_save()` the container's.
- The quick edits compare with the value the cell opened with (`pg_list_edit_was()`). Dim holds three figures in one cell: each part is compared by itself, so a new length leaves the width and height as stored.

- A cell that sends no opened value, or a blank one, is read as typed.

## What if the Units choice changed while the screen was open?
- With no weight or size box changed the save goes through. With one changed nothing is saved (`pg_measure_units_changed()`): the figure was typed under the other unit, and a posted flag never converts one.
- Edit Container and Create Container come back with the sentence, the typed figures kept and marked, the untouched ones and the units in the new choice; Save then reads them so. Edit Product and Create Product stop on the error page, as their other refusals do: "Open again" opens the screen in the new units, "Go back" the typed form.
- The quick edits do not know the units their list was drawn in: a figure typed on a list drawn before the change is read in the units of the setting.

## What was right already?
- The products sheet prints one place more where it is needed (`products-sheet-units.md`). The Workspace drawers send only the fields that were changed. A product copy copies the columns. "Modify Selected" and the shipping method and zone forms take no weight or size.

## Are figures moved earlier put back?
- No. A figure already moved by 0.0001 is left alone: nothing tells it from a typed one.

Tests: `tests/measure_unchanged_test.php`.

Related: docs/memory/commerce/measure-units-helpers.md, docs/memory/commerce/product-screen-units-and-commission.md, docs/memory/ui/container-form-units.md
