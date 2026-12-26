---
name: attribute-option-meaning-value
description: Which of Google's gender and age group values an attribute's option is: the column meaning_value, its "Not sent", the label's fallback, the known words, who writes and reads it
module: product_attribute_meaning_values
---

## How does an option called "Kadın" go out as female?
- An option of an attribute whose meaning is gender or age group holds Google's value in `product_attribute_options.meaning_value`: male, female, unisex; newborn, infant, toddler, kids, adult. The shop ties every option to a value (owner, poll 548), because a label in the shop's language was sent nowhere.
- `includes/fn/product_attribute_meaning_values.php`: the lists, their words, the check, the known words.

## What do an empty column and "Not sent" say?
- `''` is not chosen: the label goes out where it is Google's own word, as before the column, so no shop changed by the update.
- `not_sent` (`PG_ATTRIBUTE_VALUE_NOT_SENT`) is a person's "Not sent": nothing goes out, whatever the label is.
- A stored value that is none of the attribute's meaning reads as empty (`pg_product_attribute_meaning_said()`).

## Who reads it?
- `pg_product_meanings_of()` alone, so the feeds, the push and the product data say the same (`product-attribute-meaning-goes-out.md`). A marketplace's match still reads the label.
- Two options of one value are one value; two values of one product say nothing, whether they stand on one attribute or on two.

## Who writes it?
- `pg_product_attribute_option_fields_write()`, for every writer. A value of another meaning is 422 (`pg_product_attribute_meaning_values_refusal()`, asked in the settings' plan); the form empties it instead.
- A changed meaning empties the values of all options (`pg_product_attribute_settings_write()`); those sent with it are written after.
- A copied product has the same options, so its copy needs nothing.
- API `meaning_value` of an option; Workspace `option_meanings`, a line "Kadın: female".

## What fills in an option's value?
- Only a list a person sees: on the form it follows the label of a new row until a person chooses, and is filled when the meaning is changed or with the button "Fill in the known words" (whole label, about 40 languages). A stored option without a value is not filled in on opening: a save of the name alone must send nothing new.
- No other writer stores a known word: Edit Product's quick add, the API, the Workspace and the import leave the column empty. The API and `search_records` name such options in `options_not_chosen` with a suggestion, the import in its note (`pg_product_attribute_meaning_open()`).
- A word is one value of a meaning (tested). A baby is an infant; a girl is female and kids.

## What does the form show?
- A list in each row, hidden for the 'No Thanks' Option; under the list the line that names the options tied to none. The rows are drawn by the script, so without JavaScript there is no row and no list.
- The script's twin of the word search is `known_value()` in `init_product_attribute_options()`.

## Test?
- `tests/product_attribute_meaning_values_test.php`.

Related: docs/memory/commerce/product-attribute-meaning-goes-out.md, docs/memory/commerce/product-attribute-kinds-model.md
