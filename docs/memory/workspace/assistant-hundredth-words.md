---
name: assistant-hundredth-words
description: Which words and dates beside a sum count as a figure in the check for a hundredth ("on" as ten or as the English preposition, "bir güncelleme", "at 9", "5 January"), and what each lets pass
module: order_currency
---

## When is a word a figure ("on", "one", "six")?
- A sum that was read leaves " ~ " in the text, so the words on its two sides never meet. Before, "to 400 TL on 5 January" read "to on", the Turkish ten, the check gave up, and a flow was drafted at $0.08 (#22649).
- `ws_change_currency_spelled()`: a number word counts with a currency after it ("on lira"), before a verb that sets a price ("dört yap", not "bir güncelleme" or "altında olsun"), or after an English price word with the clause's end behind it ("to ten on Monday", not "to one of them", "for one week").
- It counts by its value: "ten dollars" lets 1000 pass and nothing else, so another product's sum in words no longer switches the check off. Only words that are not one number ("four ninety-nine") still do.
- Dates and hours are no figure, in Turkish, English, German, French and Spanish (`ws_change_currency_times()`): "$9 at 9" is caught. Number words are read in Turkish and English alone.

## What is not caught?
- "400 dólares" (no currency word here), and a figure beside a count in German, French or Spanish ("4 Stück für 400 €"), where 4 passes.
- "make it ten" beside "$1,000" lets 1000 pass: the ten may be the price.

Tests: `tests/workspace_change_currency_words_test.php` (words, dates, languages, every door: card, chain, bulk, flow, answer, scheduled action, outside job). No real model was asked.

Related: docs/memory/workspace/assistant-hundredth-refused.md, docs/memory/workspace/assistant-hundredfold-refused.md
