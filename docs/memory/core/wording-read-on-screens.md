---
name: wording-read-on-screens
description: "The German, Spanish and French packs read on the screens and in what a site sends: faults a word list hides, keys that took a second text, what the checks ask, what read clean"
module: lang_pack
---

## What does a pack filled from a word list get wrong?
- A short English key with two meanings gets the wording of one, and the other screen says something else: a queue's `Desk` was a writing desk, `Hours` a volunteer worked read as opening hours, `Classes` of CSS as lessons, `Start` of the designer's tour as a start date (#23508). Turkish was right in most, so the Turkish list shows none of it.
- One thing had several names, since the shards were filled by several hands: a custom form, a menu item, an ad region, a referral source, a back order.
- About 190 wordings were corrected in German, 50 each in Spanish and French; only what misled or broke, taste was left.

## Which keys took a second text (#23508)?
- `Desk (of a queue)`, `Desks (of a queue)`: Schalter, puesto, guichet. The queue screens, a queue's report, its API text.
- `Hours (worked)`: Stunden, horas, heures. `Classes (CSS)`: the designer, menus and menu items; plain `Classes` is lessons (Kurse).
- `Black (colour)`: a text highlight and a product colour, as in the designer; plain `Black` is the font weight 900 ("Siyah (900)").
- `Start (the tour)`: the button of the designer's tour. How a key is split: [[panel-shared-keys-same-english]], [[panel-shared-keys-designer]].

## What do the checks ask of a wording now?
- `pg_lang_wording_problems()` also finds a `\n` broken or left as letters, `%s` and `%d` in another order than the English without `%1$s`, and a quotation mark opened and never closed („…“, «…», “…”). They fail in `php tools/lang_pack.php <code> --check` and `check_lang.php` (`tests/tr_placeholders_test.php`). They found four texts.
- `tests/lang_pack_joined_words_test.php`: the bases a schedule sentence is joined from, and no blank added at an end.

## What does a longer word break at 390 px?
- A `pg-seg` row of three views: the Privacy centre's ran off the phone in German, Spanish and French. It carries `pg-seg-wrap`.
- A table without `table-responsive`: the contact groups of an SMS campaign pushed the page wide.
- A toolbar's quiet buttons (`.pg-toolbar-tools`) scroll sideways by design: a label cut at the right edge there is no fault.
- Held by `tests/panel_long_words_test.php`.

## How is the site's own side read on a sandbox?
- Set `config.translation_source_language` with `software_language`: with only the panel's language changed, a page's `lang`, the country list and an address keep the site's old language and look like a fault.
- An issued ERP invoice hands out the PDF kept at issue, in its first language; `get_erp_invoice_pdf.php?id=<n>&html=1` draws it again.

## What read clean?
- Sign-in, password, registration, contact, checkout and error pages; the order summary and Print Order; the ERP invoice; the texts of the customer mails (order, booking, return, withdrawal, privacy, reminder).
- Dates, money and plurals follow the language or the site's own choice of order ([[date-language-pattern]]). An ERP line says the unit in the singular, "2 Stück", "2 pièce" (`erp/erp-line-unit-shown.md`).

## What was left?
- The starter design's own words are the shop's content and stay English.
- `#` before a number in Spanish and French staff notes; a customer's mail says "n.º" and "n°".
- `format_tax_rate()` prints a point in every language.

Related: [[lang-pack-translating]], [[lang-pack-german]], [[lang-pack-spanish]], [[lang-pack-french]]
