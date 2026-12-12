---
name: contact-ease-round
description: The Contact screen's ease rounds (ER3 #15037, ES2 second round, Create and Edit Contact): what stopped adding a customer, how the form is laid out now, the posted names pinned, what is left
---

## What is this round?
- Ease round ER3 (`panel-ease-round-rules.md`): Create Contact and Edit Contact (`add_contact.php`, `edit_contact.php`, the shared `includes/forms/contact_form.php`). Job: add a customer with a phone, an address and two groups (#15037).

## What stopped the job in the first round (2026-12-11, sandbox, 41 groups)?
- 4215 px tall at 1440: nine cards, seven named "New Contact's …"; the mobile phone the 30th box; 15 work boxes in one column; 41 group switches with no search at y 3500; membership and affiliate fields open.

## What stopped it in the second round (ES2, 2026-12-12, sandbox)?
- At 390 px the Home and work card was 1919 px tall: city, state, zip and country a row each, every label repeating "Business"/"Home" inside its group, the two Fax boxes open.
- A subscription group's opt-in opened as a floating popover under the group switch; the cards and fields kept Bootstrap's `.card`/`form-control`, the switches the old `.switch` markup.

## How is the form laid out now?
- Card "Name and contact details": names, mobile phone, the screen's e-mail and opt-in; "More name fields" folded (salutation, suffix, nickname).
- Card "Home and work": Home and Work groups side by side from `xl`, Home first (most contacts are people). Labels say "Address 1", "City", "Phone", "Fax" without the group's name (the group label says it).
- The address comes from `pg_contact_form_address_fields($values, 'home'|'business')`: city, state, zip code and country `col-6 md:col-3 xl:col-6`, two by two on a phone, quarters from md, two by two again from xl where the group is half the card.
- Home: address, phone; the home fax in a fold of its own ("Fax", line "No fax number"). Work: company, job title, address, phone, VKN/TCKN, tax office; "More work fields" folded (department, office location, website, the work fax, the edit screen's Parasut ID). Architect (2026-12-12): both Fax boxes stay (a column, import, export and the API use them) and fold; a fold holding a value opens by itself.
- Card "Contact Groups & Subscriptions" (`pg_contact_form_groups_card()`): a search box with no `name`, a live "N / M chosen" in the head, the chosen groups first, a "No group matches the search." line (`assets/js/pg_contact_groups.js`).
- A subscription group's opt-in ("Opted in to its e-mails") is a row of the form under its switch (`data-pg-contact-group-opt-in`), shown while the group is on; hidden, its switch is still posted, as the popover's was.
- Look A throughout: cards `card pg-card` (the edit family's spacing stays on `.card`), fields `pg-input`, labels `form-label pg-field-label`, help `pg-field-help`, switches `pg-switch` with a `pg-text-2` label. Edit's e-mail box is a `pg-input` wrapper holding the mailto button; `pg_contact_form_mark_invalid()` gives a classless box `class="is-invalid"`.
- "Additional Notes"; last card "Membership and affiliate": two fold rows with a state line.
- Folds are `pg_settings_fold_row()` (`pg_contact_form_fold()`; `contact_form.php` defines `PG_SETTINGS_ENTRY`). A fold opens when a field of it holds a value, so a stored value or a refused box is never hidden.
- The wide layout stays.

## What pins that nothing saved changed?
- `tests/contact_form_names_test.php`: the 40 names the shared form posts and each screen's own names, the same set before and after both rounds; no field, default, right or check changed.
- `tests/contact_form_second_round_test.php`: the second round's layout and classes.

## What is left?
- The edit screen's lead journey, rhythm and feedback cards follow the form and are not part of the rounds.
- The save bar keeps the edit family's `btn btn-solid` buttons, shared by every add and edit screen.

Related: docs/memory/ui/panel-ease-round-rules.md, docs/memory/ui/screen-composition-rules.md, docs/memory/ui/edit-screen-wide-layout.md
