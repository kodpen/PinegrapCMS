---
name: language-added-later-hunt
description: Bug hunt of a second and third language added to a site open for a while (2026-12-23): index answers, prefixes, default language changed, languages switched off and on; what read clean, what is left
module: translate
---

## What was walked?
- On a sandbox, a Turkish shop with pages, products, menus, forms: English fully translated, then German, Arabic and Brazilian Portuguese added without a translation.
- Home, product, cart, checkout and an empty contact form as a visitor in `/de/` and `/ar/`; the Languages and Translation settings; the default language changed and changed back; a language switched off and on, removed and added again.

## What was fixed? (tests/language_added_later_test.php)
- The software's own words in a widget (`lang()`: a search box's name, the payment table's titles) counted as missing translations, so a fully reviewed shop or product page stayed noindex: `pg_tr_render_software_text()` leaves them out (`translation-software-wording.md`).
- While another language was the default, a language's saved prefix could be given to a third one; after the default was changed back one of the two could not be opened: `pg_tr_prefixes_posted()` (`language-address-prefix.md`).
- A language served again kept the index answers from before edits made while no language was served: sitemap.xml offered an untranslated page. They are dropped (`translation-source-save.md`).
- The open translation jobs of a language made the default went on to a paid engine: the save cancels them.

## What read clean?
- A new language is listed with every text of the last scan as missing; its pages are noindex and in neither sitemap.xml nor the hreflang alternates until translated.
- A region code (`pt-BR` under `/pt-br/`), `dir="rtl"`, canonical, `lang`, the 404 page; `/de` without a slash; `sitemap.xml` and `robots.txt` under a prefix go to the site's own.
- A language switched off or removed: its addresses answer 404, sitemap.xml and the alternates drop it at once, an old `pg_language` cookie is ignored. Removing asks first and deletes the translations; added again it starts empty.

## What looks like a fault on a sandbox and is not?
- A database restored from a dump takes `config.page_cache_generation` back, so an older kept sitemap.xml is served: raise the number after a restore.
- A script that ticks the hidden "remove" box itself meets the password manager guard; the drawer's button does not.
- A missing page under `/en/` keeps the Turkish title and heading of the site's error page: nobody has translated them. Read the new texts and translate them on Translations, and both follow (looked at with languages added on the screen).

## What was left?
- An old address of a language switched off, removed or given another prefix answers 404, a saved cart link included: whether it should lead to the source page is a product choice.
- Read in code only: mails to a customer whose language is no longer served fall back to the source language (`pg_tr_in_language()`).

Related: docs/memory/core/translated-site-visit-hunt.md, docs/memory/ui/translations-hunt.md, docs/memory/platform/language-redirect-hunt.md
