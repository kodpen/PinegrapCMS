---
name: contact-ease-round
description: The Contact screen's ease round (ER3, Create and Edit Contact): what stopped adding a customer, how the form is laid out now, the posted names pinned, what is left
---

## What is this round?
- Ease round ER3 (`panel-ease-round-rules.md`): Create Contact and Edit Contact (`add_contact.php`, `edit_contact.php`, the shared `includes/forms/contact_form.php`). Job: add a customer with a phone, an address and two groups (#15037).

## What stopped the job (2026-12-11, sandbox, 41 groups)?
- The page was 4215 px tall at 1440 (6686 at 390): nine cards, seven named "New Contact's …".
- The mobile phone was the 30th box, at the end of the home card; the e-mail sat in its own "Subscriber" card; salutation, suffix and nickname came before anything else.
- The work card held 15 boxes in one column (department, office, website, fax beside the address).
- 41 group switches in a grid at the bottom (y 3500), no search, nothing said which were chosen.
- Membership and affiliate fields, which few contacts have, stood open.

## How is the form laid out now?
- Card "Name and contact details": first and last name, mobile phone, the screen's e-mail box and opt-in switch (`pg_contact_form_name_card($values, $reach_html)`); "More name fields" folded (salutation, suffix, nickname).
- Card "Home and work": Home and Work groups side by side from `xl`, Home first (most contacts are people), stacked on a phone. Work: company, job title, address, phones, VKN/TCKN, tax office; "More work fields" folded (department, office location, website, the edit screen's Parasut ID).
- Card "Contact Groups & Subscriptions" (`pg_contact_form_groups_card()`): a search box with no `name`, a live "N / M chosen" in the head, the chosen groups first, a "No group matches the search." line (`assets/js/pg_contact_groups.js`).
- Card "Additional Notes" unchanged; last card "Membership and affiliate": Membership Access and Affiliate Information as fold rows with one state line ("No membership", "Not an affiliate", "Approved affiliate").
- Folds are the settings panes' `pg_settings_fold_row()` (`pg_contact_form_fold()`; `contact_form.php` defines `PG_SETTINGS_ENTRY` as `edit_queue_place.php` does). A fold opens when one of its fields holds a value, so a stored value and a refused box (expiration date, commission rate) are never hidden.
- The wide layout (form column, sticky picture column, save bar) stays.

## What pins that nothing saved changed?
- `tests/contact_form_names_test.php`: the 40 names the shared form posts and each screen's own names, the same set as before the round; no field, default, right or check changed.

## What is left?
- The opt-in switch of a subscription group still opens as a popover under the group switch (`collapse popover`, old markup pinned by `tests/contact_form_test.php`).
- The card titles and field labels keep the old `.card`/`form-control` markup, not look A's `pg-card`/`pg-input`; labels repeat "Business"/"Home" inside their group.
- On a phone city/state/zip/country take a row each.
- For the architect: the "Business Fax"/"Home Fax" boxes look rarely used; the edit screen's lead journey, rhythm and feedback cards follow the form and are not part of the round.

Related: docs/memory/ui/panel-ease-round-rules.md, docs/memory/ui/screen-composition-rules.md, docs/memory/ui/edit-screen-wide-layout.md
