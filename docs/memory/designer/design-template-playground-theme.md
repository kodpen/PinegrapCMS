---
name: design-template-playground-theme
description: Playground template 1.2.1: no pill buttons, the look gives their corner; what keeps its pill (stickers, badges, e-mail button)
---

## What did 1.2.1 change?
- No `btn` keeps `rounded-pill` (28 places: hero, project cards, forms, the guest book's mood picker, account, conversation and comment buttons). The look gives the corner: round under playful and Pill, 6 px under Paper, 4 px with no look.
- It left `_tlw_pending()` in `tests/design_template_look_wins_test.php` ([[design-template-look-wins]]). Its fonts already followed the look.

## What keeps its pill, and why?
- The stickers, badges, progress bars, navbar toggler and search field: they are not buttons, and the step changed only the buttons.
- The e-mail button keeps its inline 999px corner beside the class: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-playground&page=home|projects`, `data-pg-look` and `data-bs-theme` set on `<html>`: berry, clay-sky, fuchsia × playful, pill, paper, none × light, dark × 1440, 390 px. No sideways scroll, PHP message or console error.

Related: docs/memory/designer/design-template-playground.md
