---
name: form-adorn-invalid-field
description: A liveform error on a form-ghost input inside a form-adorn wrapper draws one red frame (the wrapper's), not a second inline border inside it
---

## How is a marked form-adorn field drawn?
- `mark_error()` gives the input `is-invalid`; `backend.src.css` draws the red frame on the wrapper with `.form-adorn:has(.form-ghost.is-invalid)`.
- `liveform::output_field()` (`liveform.class.php`) leaves out its inline `border: red 1px solid` (`create_error_style()`) when the field's class has `form-ghost` (`$error_style_off`, set on every call). Every other marked field keeps the inline border.

## What was wrong before?
- #13188's screen check: on Add Receipt, an Amount refused as too large showed a red rounded box inside the red frame, at 1440 and 390 px. The inline border was drawn on the borderless ghost input as well as the wrapper.
- Fixed in liveform and not in the stylesheet: the inline style beats a class rule, and it was the only source of the second frame.

Test: `tests/liveform_test.php` (`test_liveform_ghost_field_error_has_no_inline_border`).

Related: docs/memory/ui/form-adorn.md
