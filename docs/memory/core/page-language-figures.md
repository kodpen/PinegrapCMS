---
name: page-language-figures
description: A page's figures and country names are written in the page's own language, source or translated, also where the software has no texts for it; the reader that decides, the table of separators
module: lang, ecommerce, geo
---

## In which language does a page write its figures and country names?
- In the page's own, whether it is the site's source language or a translated one. A shop written in Portuguese (Brazil) with an English panel writes R$1.299,00 and "Brasil".
- Where the software has no texts for the language only its own sentences stay as they were: in the panel's language on a page in the source language.
- An e-mail, a paper for the customer and a script's answer go by the language they are written in. The panel goes by the panel's language.

## Which function says the language?
- `pg_page_language()` (`includes/fn/lang.php`): a held language (`pg_tr_hold_language()`), else a translated page's, else the site's source language while the request is a visitor's or a page is being drawn, else the panel's. `lang()` does not ask it: the words stay as they were.
- A visitor's request (`pg_visitor_request()`): a script on `pg_tr_request_scripts()` (`router.php`, the scripts the forms and links of a page go to), or an `api.php` action whose row in `includes/panel/actions.php` is `public`. The script calls of a page in the source language need no `pg_lang` for it; on a translated page they carry it as before.
- `get_page_content()` holds a `PgPageDrawing` for the whole render, so a page the panel, a campaign or the job draws has its own figures. An e-mail's page drawn inside `pg_staff_lang()` too; a line for the staff begun inside a page has the panel's.
- With no source language chosen in Settings > Languages and Translation the pages are in the panel's language (`TRANSLATION_SOURCE_CHOSEN` in `init.php`): config.php may enforce another one than the config row names.

## Where do the separators come from?
- `pg_number_separators()`: in the panel's own language from the language file's "1,234.56"; for every other language `pg_tr_number_sample()`, the site's own number format of that language, else `pg_tr_known_languages()`. No second list. The currency sign's place stands in the same table ([[currency-sign-by-language]]).
- Spanish in the panel's own language also asks the store's country (`pg_number_sample_for_country()`): 1.234,56, but 1,234.56 from Mexico to Panama, in the Dominican Republic, Puerto Rico, Peru and the US. Before (#20476) the Spanish pack had the English marks, and a price typed as 30,50 in Spain became 3,050.00.
- Asked by it: every PHP writer and reader of a figure, `software_money_format` (what the page's scripts write and read back), the quantity, offer amount and donation boxes, the percent sign's side (`erp_percent_text()`, `pg_outside_mail_percent()`), country names and the order of names (`pg_geo_country_label()`, `pg_geo_label_compare()`).

## What did it look like before?
- Greek site, English panel: €1,234.56 and "Greece"; a donation typed as 1.234 was kept as 1.23 and a quantity of 1.250 was refused. The same language added as a translated one was right.

## What does not follow it?
- Stored values, feeds, structured data, the API, webhooks and payment requests: machine format, no display writer in their files (the test reads them).
- Dates: their order is a setting. On a translated page a told day takes the page language's form (`pg_tr_day_text()`, #24231), never a field.
- The Data widget: its figures follow the page's language, unless the widget names a format (`en`, `tr`); its dates and the short K, M, B of a chart are English on any page but a Turkish one.

## How is a new visitor script kept in it?
- Add it to `pg_tr_request_scripts()`: `tests/page_language_figures_test.php` fails for a root script that writes or reads a figure and is on no list.
- The page cache needs nothing: a language has its own address, and saving the settings drops the stored pages.

Related: [[country-names-display]], [[cart-posted-quantity]], [[reader-language]], [[guest-page-language]]
