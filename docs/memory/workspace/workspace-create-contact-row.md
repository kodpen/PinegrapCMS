---
name: workspace-create-contact-row
description: /create contact (/oluştur kişi) in a channel: how the line is read, the card, the drawer for a line missing a field, the contacts right per kind, the decision as a tag; /create row still to come
---

## What does /create contact do? (CC7a, PR #10187)
- `/create contact Ada Lovelace, Acme Ltd, ada@example.com` (also `/oluştur kişi`, `kisi`): `ws_command_parse_contact()` takes an e-mail address anywhere, then the parts between commas: the name (first word the first name, the rest the last name), then the company.
- `ws_command_contact()` hands the fields to `ws_command_create_card()`, the same card as /create product: rows of first name, last name, company and e-mail, the decision tick, Create, "All fields", Cancel. No "On sale" tick: a contact has no switch (`ws_quick_create_has_switch()`).
- Written only by Create, through `ws_quick_create_save()` and the contacts writer of the catalogue (`ws_change_write_contact()`, `customer.created`). Several lines or a tag in the line are refused.

## What if the line leaves a field out?
- The required list is the catalogue's, read as `ws_change_create_check()` reads it: the contact screens' own rule, a phone number alone being enough (`core/contact-identity-doors.md`, #19125). `ws_quick_create_missing()` says that for every kind (a product's list is its name alone) and both the card and `ws_quick_create_input()` ask it.
- A part between commas that is a phone number (seven digits or more) is the mobile phone, not a name or a company.
- A line with one of them answers with the card (no row for what was not written). A line with none answers `create_preview` with `preview.missing`, and the composer opens the drawer's empty new contact.
- The drawer stars only a list of one (`ws_quick_create_starred()`): none of a contact's. Create with all of them empty is refused with "Enter a name, a company, an e-mail address or a phone number." (`ws_quick_create_missing_error()`).

## What does the strip show?
- Once the kind word is typed, the registry entry's `variants` line for it (architect, message 8138): `/oluştur kişi <ad soyad>, <şirket>, <e-posta>` with its own example. Product and group keep the command's line; before a kind, `<tür>`. `commandArgument()` in workspace.js swaps the arguments; an argument's `after` writes the comma. CC7b and CC8 add their kinds' lines there.

## Who is offered it?
- Each kind of /create is the right of its record's screen: `ws_command_create_types_for()` asks `ws_command_create_may()` per kind (products and groups the e-commerce right, a contact the contacts right, a row a table to write).
- `ws_command_gate_create()` offers /create to a person with one kind; `ws_command_create()` refuses a kind outside them with "You may not create this kind of record."; the kind popup (`ws_command_suggestions(null, $viewer)`) lists only theirs. /product keeps `ws_command_gate_product()`.

## What does the decision say?
- "{tag} was added." with no lines: the lines would show the e-mail address to members without the contacts right; the tag shows the contact only to who may see it.
- An applied proposal for a contact follows the same rule (#10778): `ws_change_decision_text()` in changes.php keeps the create and update sentences with no value lines (`ws_change_decision_private()`). A deleted contact is named "Contact #5 was deleted on Claude's proposal.", its number only, no "It held:". Architect (2026-11-20): the number alone stays; a name in a locked message would show to members without the contacts right and outlive the erased record. Other kinds keep their lines.

## What about /create row (K22)?
- Its own file: workspace-create-row-command.md.

## Tests?
- tests/workspace_command_create_contact_test.php; the kinds in workspace_commands_test.php and workspace_quick_create_test.php.
