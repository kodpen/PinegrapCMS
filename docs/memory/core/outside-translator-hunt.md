---
name: outside-translator-hunt
description: Bug hunt of an outside translator on the Translations screen (2026-12-23): two people on one row, typed words lost, a "<" cut, an old file imported, the earlier wording; what is left
module: translate
---

## What was walked?
- On a sandbox, a site translated into German and Arabic by a person who works beside its owner: the Translations screen, Export CSV and Import CSV, a source page, product, form label and e-mail text changed while the work goes on, and the languages opened to visitors.

## What was found and fixed (PR #19098)?
- Two people on one row: a save from a screen opened earlier replaced a colleague's reviewed correction without a word. The screen now sends the wording it drew (`drawn`); `pg_tr_hand_save()` (`picture-text-translation-hand.md`) refuses the first save, shows the wording stored now and keeps the typing; a second Save puts it in place. A machine translation may still be replaced at once.
- "Approve" is refused in the same way when the wording is another than the one on the screen (`translations_require_unchanged()`). `pg_tr_screen_row_changed()` decides both. `drawn` is optional: the visual editor's save sends none and is not asked.
- Words typed while a save was on its way were replaced by the answer (`saveRow()` in `translations.js`); they stay and the row stays unsaved.
- A plain text was cut at a "<" ("Gewicht <5 kg" was stored as "Gewicht"). `pg_tr_sanitize_incoming()` keeps a "<" that opens no tag; the screen's save refuses a plain text that reads as a tag (`pg_tr_text_loses_words()`).
- "Earlier wording" lost its translation when a page's text was changed twice before it was translated. The use now keeps the last wording that was translated (`pg_tr_use_previous_id()` in `store.php`, also for products and forms).
- Import CSV put the older wording of a row nobody touched over a later correction (`ui/translations-screen-csv-import.md`).
- A product's Out of Stock Message was drawn from the translations but never offered for one: `pg_tr_catalog_text_fields()` lists it.
- An Arabic earlier wording and the stored wording in the refusal were set left to right; each now has its own direction.

## What read clean?
- A changed form label or e-mail subject makes one text pending, and only that; put back, it is translated again. There is no stored stale mark that could stay.
- The page list, the tiles and the site total count the same texts; `page_ref` rows hold no text and no count reads them.
- `^^field^^` and tag checks on save and import (`content-translation-result-check.md`); a German page and a right-to-left page open with the right `lang`, `dir`, `hreflang` and robots answer.

## What is left?
- Issue #19172: the plain-text body of a form's submitter e-mail and the Header and Footer of a plain-text order receipt are not offered for translation.
- The Translations screen needs a manager; a translator's role is the owner's to ask for (`translations-screen-overview.md`).

## Where is it tested?
- `tests/outside_translator_test.php`.

Related: docs/memory/ui/translations-screen-row.md, docs/memory/ui/translations-glossary-csv-hunt.md, docs/memory/core/content-translation-result-check.md
