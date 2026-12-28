---
name: currency-sign-by-language
description: Where the currency sign stands beside a figure (1.234,56 €, € 1.234,56): the patterns by language (Unicode CLDR 49.1), the money printer and its script twins, the setting
module: order_currency, ecommerce, data_view
---

## On which side of a figure does the currency sign stand?
- Where the language the page, e-mail or paper is written in puts it: "1.234,56 €" in German, "€ 1.234,56" in Dutch (below zero "€ -12,00"), "1 234,56 zł" in Polish, "R$ 1.234,56" in Brazil. The panel goes by the panel's language. Which language that is: `pg_page_language()` ([[page-language-figures]]).
- Turkish and English write it before the figure without a space, as every language did before PR #20230.
- The space is a no-break one (U+00A0). A figure and its sign never part at a line's end.

## Where is the pattern of a language?
- The last column of `pg_tr_known_languages()`, beside its number format, written as a negative amount: `-1 ¤`, `¤ -1`, `-¤1`. Source: Unicode CLDR 49.1 (`cldr-numbers-full`), the standard currency pattern in Latin digits; Portuguese is Portugal's, `pt-BR` Brazil's.
- The panel's own Spanish asks the store's country too ($129.00 in Mexico): [[currency-sign-spanish-country]].
- CLDR's direction marks (Arabic, Hebrew, Persian) are left out: the amount stays plain text. The browser lays it out right to left.
- A language not in the table has the sign in front.

## What does the setting "Currency sign" do?
- Settings > Languages > Site languages: By language (the default, no row), Always before the amount, Always after the amount; the `config_text` row `currency_sign` (`before`, `after`).
- A language already on the chosen side keeps its own space ("€ 1.234,56" in Dutch under "before"); another takes the plain form of that side. It holds for the panel too.

## How does code print money?
- `pg_format_money()`, `pg_money_text()`, `prepare_amount()`, `erp_money_out()` and the others; all end in `pg_money_placed($figure, $symbol, $suffix, $sign)` (`includes/fn/order_currency.php`). A place that has only a figure and a symbol calls that one.
- Scripts: `software_place_money()` on the site (`frontend.src.js` and its hand-kept `.min` twin; the pattern is `software_money_format.sign`), `pgMoneyPlaced()` in the panel (`backend.src.js`; the screen hands over `pg_money_sign_pattern()`), `_sdMoney()` in the designer.
- SQL that writes an amount to search it (`pg_erp_account_list_search()`) takes both sides from `pg_money_placed('|', …)`.
- A symbol stored with a blank of its own ("CHF ") brings it only under `-¤1`; elsewhere `pg_money_symbol_bare()` takes it off. The installer stores "AED" with U+00A0, which PHP's `trim()` leaves on: "(29.31 AED )" (#20987).
- A paper whose PDF font lacks the sign gets the code on the same side (`pg_pdf_currency_signs()`).
- A currency named by its code keeps it after the figure in every language ("1.234,56 CHF", "2.469,00 $ USD").

## What does not follow it, and why?
- The sign before a box an amount is typed into (donation, quick add, panel boxes): it is the box's label.
- Exchange rates ("1 $ = 41,20 ₺"), the e-document limits and the smallest order under Settings > Accounting: after the figure in every language, as before.
- A spreadsheet cell shows the format its file holds; Excel and CSV exports hold figures; feeds, structured data, e-invoice files and the API are machine form.
- A price a site's owner or a design template wrote into a text ("save $3"). The gift card texts a template stores when it is installed take the panel's language of that day.
- An SMS writes an order's total with a plain space (`pg_sms_order_fields()`): a no-break one would put the message into the 70-place alphabet.

## What holds it?
- `tests/currency_sign_by_language_test.php`: Turkish and English to the character, seven languages, the script twins, and a scan that fails when a file puts a sign beside a figure by itself; its list names the places above.

Related: [[page-language-figures]], [[currency-symbol-as-text]], [[whole-unit-currency-printing]]
