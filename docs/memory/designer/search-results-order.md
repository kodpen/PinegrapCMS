---
name: search-results-order
description: The Search Results widget's "Order of results" (result_order): products first, pages first or by relevance; how a title matches in any language, which templates list pages first
module: site_search_order
---

## What does "Order of results" do?
- A setting of the Search Results widget under "Search only in": cfg `result_order`, read by `pg_search_order_setting()` (`includes/fn/site_search_order.php`). `products` (products first) is the default and what a missing or unknown value means; `pages` puts the pages before the products; `relevance` mixes them.
- Featured results (Search Keywords, promoted results) stay on top in all three: the site's owner put them there.
- The label is not "Order": that key is translated as a purchase order ("Sipariş", "Bestellung").
- Owner (2026-12-24): the three values, products first as the default, the Support Center of the shipped templates with pages first; an installed site changes only when its owner changes the setting. Why: on a new shop the word for "return" listed 20 products, whose Details text names returns, before the Shipping and Returns page (#19638).

## What is "by relevance"?
- Rank 1: the title holds the whole query. Rank 2: it holds every word of it, in any order. Rank 3: the rest, found by its text or by a synonym. Within a rank today's order stays (products, then pages, each list in its own order).
- `pg_search_order_rows()` is pure and reads only the titles of the rows the search found. The count, the pages, "Skip the first results" and the click script read the ordered rows.

## How does a title match without knowing the language?
- Both sides are folded alike: case, accents, the Turkish dotted and dotless i, ß, Arabic and Persian letter forms and digits; a word matches anywhere in the title. No language is read by name.
- Scripts without spaces: Han characters in pairs, a katakana run as one word, hiragana only when nothing else is there, a Thai, Lao, Khmer or Burmese run as one word.
- Without the intl extension accents stay: a word matches only as it is written ("ucreti" does not find "Ücreti"); the rest is the same.
- Cost with 50,000 found rows: 8 ms for pages first, 29 ms for relevance; the search before it takes far longer (#19672).

## Which templates list pages first?
- One whose site search stands on its help page. A page that the site's own search boxes post to (a form whose action is that page) is the general search and keeps products first: forum, magazine, market, news, social. A search over pages alone (playground) needs no order.
- `test_site_search_order_in_every_template()` walks every template by that rule, so a new one is checked from its first day; its list of templates still to come may only shrink.

## Which screens are not changed?
- The classic Search Results page (`get_search_results.php`), the header's product search and `article_suggest.php`: they do not read the setting.
