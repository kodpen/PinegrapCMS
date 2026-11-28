---
name: software-language-setting
description: Site Settings > General Software Language select: drawn whenever config.software_language exists; the save writes only an offered code the column's ENUM lists, else asks for the upgrade.
module: software_languages
---

## When is the Software Language select drawn?
- Whenever the column `config.software_language` exists, never by its value (`pg_software_language_setting_selected()` in `includes/fn/software_languages.php`; null = not drawn), printed first in the Software card.
- An empty or `undefined` stored value selects the running language (`pg_software_language_pick()` of config.php's enforced and default codes, else `en`), so the next save stores a real code.

## What may its save write?
- `general.save.php` writes the column only when `pg_software_language_save_decision()` says `write`: the column exists, the posted code is offered (`pg_software_languages()`) and the column's own ENUM lists it (`SHOW COLUMNS FROM config WHERE Field = 'software_language'`, `pg_software_language_enum_codes()`).
- A code that is not offered refuses with "Choose a software language from the list.".
- A code the column cannot hold yet (files of 2026.11.0 before step 11.0.281) refuses the save with "This language needs the database upgrade. Run the software update first, then choose it again.".
- Nothing posted, or no column: the column is left alone. An empty value is never written.

## Why is it decided this way?
- #12308: `prep.php` and the save both tested `$row['software_language'] != NULL`, so an empty stored value hid the select for good and the panel could not repair it.
- The session is non-strict (`router.php` sql_mode), so `'de'` saved into an `ENUM('en','tr')` was stored as `''`.
- No schema step: the column and its codes are as 11.0.281 left them.

The list itself and the 17 codes: [[software-languages]].
