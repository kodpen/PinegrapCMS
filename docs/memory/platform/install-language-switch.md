---
name: install-language-switch
description: Installer: a language chosen in the menu or tiles draws the wizard in it; typed fields return without passwords; requests carry the language; translated notes of database steps
module: install_language
---

## What happens when a language is chosen in the wizard?
- `switchLanguage()` (`assets/js/pg_install.js`) posts the form's fields to `install/index.php` as `install_action=language`; the server keeps them in the session's form and answers 303 to `?local=<code>`, the address a link opens. The page draws the fields and the open step again (#21034).
- Before this the choice only set the new site's language: the menu said "Türkçe" and the wizard stayed in the browser's language.
- A country goes along only when the person chose it; otherwise the new language suggests its own.
- A tile chosen with the arrow keys waits 900 ms, so passing over a language does not load the page. A click switches at once.
- Nothing switches while an installation runs (the menu is hidden), nor when `config.php` sets `ENFORCEMENT_SOFTWARE_LANGUAGE`.
- A backup file chosen for upload is lost, as a page cannot fill a file field.

## What happens to the passwords?
- They are never sent: only the names of the password fields that held something (`typed_passwords`), and the server drops any field with "password" in its name (`pg_install_language_fields()`).
- The field comes back empty with "The language was changed. Type the password again."
- `pg_install_language_step()` opens the first step that asks one again, not a later one: an empty database password is allowed, so nothing before "Install" would say it is missing.
- The answer "replace the existing site" is asked again too.

## In which language do the script's own requests answer?
- In the page's: every request and link of the inline script uses `pg_install_address` (`?local=`). Before, a refused database connection was said in the browser's language. The design preview keeps its own `local`, the new site's content language.

## What do the run and the upgrade's list say of a version?
- `pg_install_schema_note()`: "the database is updated", or the warning in `pg_install_schema_warnings()` (2026.3.6, 2026.4.2, 2026.4.8). The `[SCHEME]` line of `changelog.txt` is English only and is no longer printed there.
- A `[SCHEME]` line that warns (takes a while, copy before upgrading) and has no sentence there fails `tests/install_language_test.php`.

Related: docs/memory/platform/install-screen-frame.md, docs/memory/platform/install-country-field.md
