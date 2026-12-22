---
name: design-template-clinic-theme
description: Clinic template 1.5.2: no pill buttons, the look gives their corner; it left the look-wins pending list
---

## What did 1.5.2 change?
- No `btn` keeps `rounded-pill`: Book Online and Request an Appointment beside the booking, the AI summary's two buttons, the post page's share links. The look's `--pg-radius-*` gives the corner (8 px under modern-soft, 6 px under Paper, round under Pill).
- It left `_tlw_pending()` in `tests/design_template_look_wins_test.php` ([[design-template-look-wins]]). Its fonts already followed the look; nothing else changed.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-clinic&page=home|appointment`, `data-pg-look` and `data-bs-theme` set on `<html>`: deep-teal, nordic, ocean × modern-soft, pill, paper, none × light, dark × 1440, 390 px. No sideways scroll, PHP message or console error. `book_online` has no preview page.

Related: docs/memory/designer/design-template-clinic.md
