---
name: product-attribute-meaning-goes-out
description: An attribute's meaning (colour, size, gender) in the product data, the Google rows and push, a marketplace's first match and the importers; what Google takes, read at its pages
module: product_attribute_meanings
---

## Who reads a meaning?
- `includes/fn/product_attribute_meanings.php`, loaded by its readers. `pg_product_meanings_of($rows)` gives a product's labels by meaning (rows of `pg_product_several_rows()`; "No Thanks" and views left out); `pg_product_meanings_google()` leaves what Google takes; `pg_product_meanings_merchant_api()` and `_jsonld()` write it their way.
- The feed: `google_tsv` and `google_xml`, columns `color` to `age_group` after `item_group_id`, for every product, in a variant set or not. No further query.
- The push: `pg_merchant_product_input()` takes `$item['meanings']`, read once for the batch by the connector. Product data: `pg_product_jsonld_meanings()`, the part `meanings` of `pg_product_jsonld_apply_parts()`.
- A shop without a meaning sends the same bytes: no column, element or property is added.

## What does Google take? (support.google.com/merchants, read 2026-12-25)
- `color` (answer/6324487): at most 100 characters, 40 a colour, 3 colours with "/" between them, no comma, no number alone, no "#", more than one letter outside Chinese, Japanese and Korean.
- `size` (6324492): 100 characters, several with "/" and no comma, no "n/a", "none", "multisize". `material` (6324410): 200 characters, 3 with "/". `pattern` (6324483): 100 characters, one value.
- `gender` (6324479): `male`, `female`, `unisex`; `age_group` (6324463): `newborn`, `infant`, `toddler`, `kids`, `adult`; both in English. The Merchant API writes them in capitals (its discovery document, products_v1).
- Variants (6324507): one `item_group_id`, and the standard fields on each variant. `item_group_title` and `variant_option` are asked for beside them since May 2026: not sent.

## And the search engines' product data?
- developers.google.com "Merchant listing" and schema.org (same day): `color`, `size`, `material`, `pattern` as text; `audience` is a `PeopleAudience` with `suggestedGender` and `suggestedMinAge` / `suggestedMaxAge`: newborn 0-0.25, infant 0.25-1, toddler 1-5, kids 5-13, adult 13 and no end.

## What is left out?
- A value Google refuses, and the whole meaning when one of its values is refused or there are more than it holds: which of five colours come first is not known.
- A gender or an age group whose option has no value and no label that is Google's own word (`attribute-option-meaning-value.md`).
- A label with a comma, but for one comma alone between two digits: a decimal mark, sent as a full stop ("42,5" as "42.5"). An option of the kind number sends its amount.

## And the OpenAI feed? (developers.openai.com/commerce/specs/feed, read 2026-12-26)
- `color`, `size`, `material` are free text; `gender` and `age_group` take Google's words: all five from the same reader. No field for a pattern.

## How does a marketplace's variant attribute find its option?
- `mp_listing_variant_value()`: the attribute's name; then the one option whose meaning is what the marketplace's name says ("Beden" is a size) and whose value is on the list; then the first value on the list, as before. After it the value a person chose for the article, and last the meant option as free text where the category allows that. So no answer of a person is replaced.
- Two options of the same meaning: neither is taken.

## What does an import set?
- `pg_import_product_option()`: an attribute it makes gets the meaning of its name through `pg_product_attribute_settings_save()`; an attribute that exists is not changed.
- Names are in one list, `pg_product_meaning_names()`, English and Turkish, the whole name only ("Frame color" says nothing).

## Test?
- `tests/product_attribute_meanings_test.php`.

Related: docs/memory/commerce/product-attribute-kinds-model.md, docs/memory/commerce/product-attribute-several-goes-out.md, docs/memory/commerce/merchant-center-push.md, docs/memory/commerce/marketplace-variant-attributes.md
