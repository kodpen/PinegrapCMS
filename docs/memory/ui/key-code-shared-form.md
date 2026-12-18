---
name: key-code-shared-form
description: The key code create and edit screens share includes/forms/key_code_form.php: the checks, the offer-code clash, the values, the generator, what stays in the screens
---

## Where is the key code form?
- `includes/forms/key_code_form.php` (gate `PG_FUNCTIONS_DIR`), loaded with `require_once` by `add_key_code.php` and `edit_key_code.php`. Done in #3010.
- Both screens still draw `includes/templates/edit_key_code.php`, chosen with `$screen` (`offers_keycodes_names_test.php` reads it there).

## What does a save share?
- `pg_key_code_form_validate($liveform, $id, null, $stored_code)` (`null` id on create): Offer Code required and an offer found for it; a typed code not used by another key code (edit leaves its own id out) and not an offer's own code; a typed expiration date valid. Create may leave the code empty for the generator.
- Edit and the list's quick edit pass the row's stored code: a code left exactly as stored is not looked up, as the API's update does. The affiliate flows give one code a row per offer, so before, every save of such a row read "already in use". A changed code, case alone included, is checked.
- Why the offer check: checkout applies an offer's own code first and never reads a key code with the same code (`api/api-catalogue-writes.md`). The API refused it before; the panel screens did not until #3010.
- `pg_key_code_form_values($liveform, $code)`: code, offer code, enabled, stored expiration date, notes, single use, report. The screens `array_merge()` the user id (and the edit id) after it.
- `pg_key_code_form_generate()`: ten CSPRNG characters 0-9/A-Z, checked against `key_codes` and `offers`, 50 tries, `''` after (the create screen then stops with an error). It replaced the recursive `generate_key_code()` of the create screen.
- Lookups go through `pg_key_code_form_taken($table, $code, $except_id)` (db_q); validate and generate take a stub in tests.

## What stays in the screens?
- Create: the quantity checks (1,000 limit, `limit=false` bypass), the generate loop and INSERT, the notices.
- Create with a Quantity above 1 empties the typed code before the checks (`pg_key_code_form_batch_code()`): every code is generated, so the typed one is neither written nor checked.
- Edit: the not-found guard (`panel_id_gate_test.php`), the row load, delete, 'Key Code is required', the UPDATE.
- Test: `tests/key_code_form_test.php`.

## When does the edit screen write Enabled?
- Only when the box was changed there. The template prints a hidden `enabled_was` (edit only) and the screen passes the stored `enabled` as `pg_key_code_form_values()`'s third argument; when the posted box equals `enabled_was` the stored value is written back. A form without `enabled_was` (and create) writes the box.
- Why: a completed order sets a used single-use code to `enabled = '0'` (`pg_order_complete_key_code()`); a notes save on a screen opened before that enabled the used code again. The list's quick edit (`pg_key_code_quick_update()`) already wrote only a change.
