---
name: row-end-switch-feedback
description: Where the error sentence of a switch at the end of a list row goes: in the row's text column the switch names with data-pg-feedback-in (#16503)
---

## Where does a row-end switch's sentence go?
- Under the row's text column (the label and its meta lines), never beside the switch. A switch standing directly in a `.pg-card-inner-row`, with no `.switch` wrapper or `.form-field`, otherwise got its `.invalid-feedback` right after it, as a flex item of the row that squeezed it (worst at 390 px).

## How does a screen ask for it?
- The text column gets an id and the switch `data-pg-feedback-in="<that id>"`. `pgPutFeedback()` (`assets/js/backend.src.js`) appends the message there, `pgFieldFeedback()` finds it as that element's last child, so `pgFieldInvalid(el, on, message)` makes, links (`aria-describedby`, other ids kept) and removes it; `pgPlaceInlineFeedback()` moves a server message printed after the switch there too.
- First user: Send e-mail without approval (`api_app_mail_send_section_html()`, `<prefix>_mail_text`), which replaced a drawer-only placement in `api_settings.php`.
- Chips fields keep their own place (after `el.pgChipsBox`, #16474); the attribute wins over every other rule when present.

## How is it tested?
- `tests/bs6_inline_feedback_test.php`: a switch at the end of a list row, marked, linked, cleared, and a server message moved into the column.
