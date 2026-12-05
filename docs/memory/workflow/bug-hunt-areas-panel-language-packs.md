---
name: bug-hunt-areas-panel-language-packs
description: Bug hunt of the panel's language packs (2026-12-04): the language list, the Software Language select and its save, lang()'s fallback; read clean, nothing fixed, no issue
---

## What was the area?
- The panel's software languages after PL1–PL3 (#12071, #12091, #12581) and #12310: `includes/fn/software_languages.php`, `lang()` and its loader in `includes/fn/lang.php`, Site Settings > General "Software Language" (`includes/settings/prep.php`, `general.save.php`) and the reload after a language change (`settings_pane.php`, `pg_software_language_changed()`).
- Also read: who picks the language (`init.php`, `router.php` `?local=` and `dedect_user_language()`, `get_file.php`, the installer and `install_cli.php`), `api_text_language()`, `pg_date_day_dot()`, the date pickers' week start, `languages_settings_fold.php` only for whether it touches the panel language (it does not: it is the site's translation languages).

## Why did it read clean?
- There is no install, update or remove of a pack in the panel: a language is offered when the catalogue lists it, the ENUM can hold it and its files are on disk (`core/software-languages.md`). A half-copied pack reads the shards that are there; a shard that does not decode is skipped; the compiled cache's signature holds each file's time and size, so a finished copy rebuilds it.
- A key the language lacks shows the English text, never the key (`lang()` keeps the string). German holds 79,913 keys against Turkish's 81,647; the date picker's names and the short months have German wording with no quote or backslash that would break the script they are printed into.
- The save writes only an offered code the column's ENUM lists, refuses with a sentence otherwise and never writes an empty value; an empty or `undefined` stored value starts the select on the running language (#12310).
- A changed language reloads the page behind the dialog; an enforced language (`ENFORCEMENT_SOFTWARE_LANGUAGE`) keeps the page as it is, since nothing changes what it speaks.
- Who may change it: the General pane's own gate; nothing else writes `config.software_language`.

## What was out of the hunt?
- A language per user and removing the language a user is set to: no such setting exists, by the owner's decision (`workflow/decisions-made-product-118.md`).
- Wording and plurals (`bug-hunt-areas-german-panel.md`), the Languages and Translation pane's rows (`bug-hunt-areas-settings-panes-after-tidy.md`), the pack tool `tools/lang_pack.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/software-languages.md, docs/memory/core/software-language-setting.md
