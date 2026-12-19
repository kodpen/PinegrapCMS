---
name: get-file-error-page-language
description: get_file.php's Secure Mode loop guard 500 page speaks one language, chosen without the database (config file's language, else the browser's), title and "Error:" label included
module: request_scheme
---

## In which language is get_file.php's loop guard 500 page?
- Architect (2026-12-19, agent channel note 39): the whole page is in one language, chosen by the database-free rule (the config file's language, else the browser's language), the same rule as the Secure Mode test page; the title and the "Error:" label are in that language too. The page never queries the database.
- Before, the message was in that language while the title and "Error:" stayed English (`<html lang="en">`), so a Turkish browser read a page in two languages.

## Which functions build it?
- `pg_secure_mode_loop_guard_language()` (`includes/fn/request_scheme.php`): `pg_software_language_without_database()` over `ENFORCEMENT_SOFTWARE_LANGUAGE`, `DEFAULT_SOFTWARE_LANGUAGE` and `Accept-Language`.
- `pg_secure_mode_loop_guard_translator($language)`: the language files' wording (`pg_lang_map()`), English where a sentence has none.
- `pg_secure_mode_loop_guard_page($url, $language, $translate)`, pure: the whole HTML, the lang attribute (a code that is not a language tag is written `en`), the title and label from the key `Error`, the text of `pg_secure_mode_loop_guard_text()`. Tested in `tests/request_scheme_test.php`.
- `get_file.php` answers 500 with it directly, not through its `output_error()`, whose title and label are English. `init.php` still passes `pg_secure_mode_loop_guard_message()` (the text alone) to its own error page.
