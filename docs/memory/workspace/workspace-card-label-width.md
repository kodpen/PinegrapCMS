---
name: workspace-card-label-width
description: A Workspace card's label column stops at two fifths, so one long label does not leave the values a letter wide: which cards, the rule, why not max-content (#22880)
---

## What went wrong?
- A submitted form's card and the slash commands' preview gave the label's column its longest label on one line (`max-content`). The starter's Blog form has a label of 110 characters: of 521 px it took 498, and every value of the card stood one letter under the other; in the preview the values had no width at all.

## What is the rule?
- `grid-template-columns: fit-content(40%) minmax(0, 1fr)`, with `overflow-wrap: anywhere` on the label and the value: short labels keep their own width, a long one wraps within 40%.
- `min-width: 6rem` on the label where the card had that floor (`.ws-form-card-fields`, `.ws-change-fields`).
- A label a person can write (a form's field, a table's column, a record's name) never gets a `max-content` or `auto` column beside its values.

## Which cards?
- `.ws-form-card-fields` (`ws_form_cards_html()`: under every text that tags a submitted form), `.ws-preview dl` (`/task`, `/create` and the other commands' previews), `.ws-change-fields` (proposed changes). `.pg-kv` stops at 55%.

Tests: `tests/narrow_column_css_test.php`.

Related: docs/memory/ui/narrow-column-status-dot-and-table-bar.md, docs/memory/workspace/workspace-tag-card.md
