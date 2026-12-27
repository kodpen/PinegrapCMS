---
name: row-end-switch-feedback
description: Where the error sentence of a switch in a flex row goes: a row-end switch's text column (#16503), or the cell under a switch standing before its label (#21977), named with data-pg-feedback-in
---

## Where does a row-end switch's sentence go?
- Under the row's text column (the label and its meta lines), never beside the switch. A switch standing directly in a `.pg-card-inner-row`, with no `.switch` wrapper or `.form-field`, otherwise got its `.invalid-feedback` right after it, as a flex item of the row that squeezed it (worst at 390 px).

## How does a screen ask for it?
- The text column gets an id and the switch `data-pg-feedback-in="<that id>"`. `pgPutFeedback()` (`assets/js/backend.src.js`) appends the message there, `pgFieldFeedback()` finds it as that element's last child, so `pgFieldInvalid(el, on, message)` makes, links (`aria-describedby`, other ids kept) and removes it; `pgPlaceInlineFeedback()` moves a server message printed after the switch there too.
- A switch standing before its label (`d-flex align-items-center` with the switch, then the label): the cell holding the row and its help gets the id `<switch id>_cell` (`_text` when the label and help share a column) and the switch names it, so the sentence stands under both.
- First user: Send e-mail without approval (`api_app_mail_send_section_html()`, `<prefix>_mail_text`), which replaced a drawer-only placement in `api_settings.php`.
- Chips fields keep their own place (after `el.pgChipsBox`, #16474); the attribute wins over every other rule when present.

## What was the symptom of a switch before its label (#21977)?
- Settings › Bookings, "No staff member takes this service" refused: the sentence stood between the switch and its label, which was pushed to the far edge on two lines.
- Mended with it, every bare-row switch whose save can refuse it: the helpers `$booking_switch`, `pg_commerce_settings_switch()`, `pg_commerce_settings_group_switch()`, `pg_accounting_settings_switch()` and `pg_maintenance_settings_switch()`; the redirect payment, carrier label, SMS, WhatsApp, İYS and address suggestion switches, Mailchimp's Automation, the SMS and WhatsApp messages, voice messages and call background effects.
- Not given a place: a switch no save refuses, and "A product can have several of these", whose form prints its own message.
- A cell holding another field after the switch (an SMS message's text) wraps the row alone: the text's own message lookup would otherwise take the switch's sentence.

## How is it tested?
- `tests/refused_switch_place_test.php`: reads the source for a field refused by its name and drawn as a switch in a bare row without a place, counts the helpers that draw a switch of a given name, and checks that the named cell holds the row. It fails on a new one: name a place, or list the helper when no save refuses what it draws.
- `tests/bs6_inline_feedback_test.php`: a switch at the end of a list row, marked, linked, cleared, and a server message moved into the column.
