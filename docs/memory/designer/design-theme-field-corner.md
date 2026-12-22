---
name: design-theme-field-corner
description: The corner of a field taller than one line (text area, open list, input group beside one) in a look: at most a surface's, so Pill draws no oval; why :where() and min() in base.css
---

## Which corner does a text area get in a look?
- `assets/css/themes/base.css`: `min(var(--pg-radius-input), var(--pg-radius-lg))` for a `textarea`, a `select` with `multiple` or a `size` other than 1, on `.form-control` and `.form-select`. The small and large sizes use `--pg-radius-btn-sm` / `-lg` in the same `min()`, as their one-line fields do.
- A one-line field keeps the look's own corner: fully round under Pill.
- In an input group that holds such a field, the button and the text beside it stretch to its height, so they take the same limit (`:has()`).
- A file field, a colour field and a one-line floating field are one line high and stay round.

## What did it fix?
- Under Pill every field had `50rem`, so a contact form's message was an oval and its first and last lines ran into the curve (#17445).
- Playful, Glass and Display have round buttons but a small field corner: there only the small and large text areas and a button beside a text area were ovals. Every other look draws as before.

## What must a change here keep?
- `:where()` keeps the weight of the one-line rules, so a template's or User Styles' own corner, and Bootstrap's joined corners in an input group, still win.
- A look may write `0` without a unit. `min()` of that and a length is invalid and the corner falls back to 0, which is the smaller one anyway.
- No token of its own: a look sets `--pg-radius-input` and `--pg-radius-lg`.
- Test: `tests/design_theme_field_corner_test.php`.

Related: docs/memory/designer/design-theme-look-and-palette.md, docs/memory/designer/design-theme-new-palettes-drawing.md
