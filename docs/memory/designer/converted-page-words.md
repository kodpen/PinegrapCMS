---
name: converted-page-words
description: The words a classic layout prints with lang(), on a page converted to design elements: stored with their key (props._words) and said in the page's language at every draw
module: converted_words, layout_convert, widgets_parts
---

## In which language does a converted page say "Categories" or "Found 3 items for"?
- In the one the classic page says them in: the language of the page's address, else the site's, asked at every draw. Before, a page on the stock layout kept the English words, and the Edit and Back buttons of a record the language of the person who ran the move.

## How are the words stored?
- The converter writes each `lang()` piece with private-use marks (`pg_cw_mark()`, `includes/fn/converted_words.php`); `pg_cw_store()` takes them out at the end: the element keeps the English text, and `props._words` names the field and its parts: `{"text": [["Categories"], ":"]}`, an attribute as `attr:title`, a word with values as `["Found {var:1} items for: {var:2}", "^^__result_count^^", "^^__search_query^^"]`.
- A text in the widget's settings (the cart's `empty_message`) keeps its parts in the setting `words`.
- A new word in a piece map: `text:<English>` for a whole value, `pg_cw_mark()` inside an `html:` value. Plain words of a layout file are not marked: classic prints them as written.

## Who says them?
- `pg_sw_say_labels()`, the door every widget draw passes, calls `pg_cw_say()`; the settings go through `pg_cw_say_cfg()` in `_expand_system_widgets()`.
- A text changed in the editor no longer equals its stored parts: it is drawn as typed, and so for good.

## What about the site's own translations?
- The said fields are named in `_softwareProps` and `_softwareAttrs`: not listed on the Translations screen, not counted as missing ([[translation-widget-fixed-labels]]).
- With words of the site's own in the same text ("Categories of our shop") another language leaves the whole text to its translation.

## What still says the words of the conversion?
- Pages converted before this: their trees hold no `_words`.
- Page types whose stock layout is not read but replaced by the widget's starter (`pg_layout_type_stock_code()` reads the catalog, the catalog detail and the order form): the starter has the words of the panel's language.
- The singular and plural of one label ("Applied Gift Card" / "Applied Gift Cards"): the converted page has the plural.

Tests: `tests/converted_words_test.php`.
