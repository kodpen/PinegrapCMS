---
name: look-field-row-width
description: Add and edit screens (look A, ERP included): how many fields share a row follows the row's own width by min-width steps, so the open Assistant column cuts no date, amount or count
---

## Why does a field on an add or edit screen take more than its span?
- `md:col-3` and the other spans ask the window. The form is the left of two columns and the open Assistant column takes its share: a row was 445 px at a window of 1280 px, 566 px at 1440 px, and a quarter of it cut a date (45 px of text for 77) (issue #23111).
- `backend.src.css` ("Look A: add and edit screens") adds steps from md up by the width of the row, for every `pg-measure-edit` screen. The spans are unchanged where the row has room.

| Span | Half of the row under | Whole row under |
|---|---|---|
| 3 | 39rem | 19.5rem |
| 4 | 36rem | 24rem |
| 6 | (its span) | 26rem |

- A field alone in its row (`pg-field-span-N`): its control has a floor, 10rem for 3, 11rem for 4, 12rem for 6.
- Two groups of fields side by side, each a `<section>` with its own row (home and work of a contact): one under the other under 40rem. The rule carries the same `:not()` as the single field's, or that one outweighs it. The gap comes from the row (`g-7`), not from `mt-7 xl:mt-0`.
- Left out: `dt` / `dd`, and a column pushed by an `offset-` class (its margin and half of the row would not fit).
- A new field needs only its span class. `tests/look_field_widths_test.php` pins the steps, the floors and their order: the narrower span stands later and wins on `md:col-6 xl:col-4`.

## How does a rule follow the row's width without a container query?
- `min-width: min(50%, (39rem - 100%) * 999)`: a percentage is of the row, so the second value is negative (no floor) from 39rem and huge under it. `max()` joins the steps.
- No container query on the cards: containment can hold a maximized (fixed) text editor inside its card. This is the reason by the CSS rules, not a fault that was seen.

## An amount box holds words ("in the till currency"): who gives way?
- The words: `form-adorn-text text-truncate` takes half of the box at most. They took all of it on Add Till, Add Account and Transfer at 1280 px, column closed. A sign or a currency code is written without `text-truncate`.

## What was left as it was?
- Selects whose longest choice is cut by some letters, and the line tables of the ERP documents (Quantity, VAT %), whose boxes are narrow at every window width: another layout, not the row's.
- The rule reads columns of a `.row` only: a column straight inside another column stays a sliver (Base Rate of a shipping method did).
- Button columns are `md:col-auto`, not `md:col-2`: a sixth of a narrow row is less than a button's words (Edit Expense).

Related: docs/memory/ui/look-field-widths.md
