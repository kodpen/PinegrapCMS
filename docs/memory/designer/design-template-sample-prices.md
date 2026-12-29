---
name: design-template-sample-prices
description: Sample prices of the design templates per base currency (prices array, pg_design_template_price functions), the "From %s" wording in Turkish, what still names dollars in a text
module: design_template_prices
---

# Sample prices of the design templates

## How does a template write a sample price?

- As data, one amount a currency in major units: `'prices' => array('USD' => 80, 'EUR' => 75, 'GBP' => 65, 'TRY' => 2500)`. `includes/fn/design_template_prices.php` reads it: `pg_design_template_price()` the amount (to sort on, or times 100 for a booking), `pg_design_template_price_text()` the words, `pg_design_template_price_from()` "From $45".
- The amount is the site's base currency's; a currency without its own takes the dollar's figure, nothing is converted (¥385,000 on a yen site).
- An integer shows no decimals ("$80"); a menu's price is written with them (`2.80`, `11.00`) and shows its currency's: "11.000 KWD", "¥11".
- A price inside a sentence is a `%s` of the sentence, its unit too: `lang('%s a month')`, `lang('Coffee Break from %s a person')`.

## Why not `lang('$80')`?

- The text then follows the language, not the currency: a Turkish site selling in dollars showed ₺2.500 in the clinic's list and $80 in its booking, a German site in euro showed dollars. Clinic, salon, café, law firm, realty, portfolio and app studio did so until PR #23586; the dealership's cars before.
- Only sites made from a design afterwards get it; saved pages keep their texts.
- Test: `tests/design_template_site_prices_test.php` refuses an amount with a sign in a text of these seven and holds the four currencies.
- The Courses template still has `lang('$79')` beside its `prices` (`pinegrap-courses/parts.php`).

## What about the Turkish suffix?

- `From %s (a price)` ("%s'den itibaren") is the Turkish wording of a lowest price; a language without it takes `From %s`. The suffix fits the lira amounts in the templates, so choose amounts whose last word takes 'den ("bin", "yüz"); in another currency ("$90'den") it can be off by a vowel, as no function reads a number's last vowel.

Related: [[design-template-sample-figures-words]], [[currency-sign-by-language]]
