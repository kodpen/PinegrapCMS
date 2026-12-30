---
name: site-keeper-checks-numbers
description: Which numbers and plain-text addresses of a Site keeper's text are asked about (order #777777, /no-such-page) and which stay free (3 steps, a year, 24/7), in which languages
---

## Which numbers are refused where the run did not read them?
- An amount: a sign, a currency or a percentage at a number.
- A record's number (`ws_keeper_record_numbers_in()`): three digits or more after "#" or "№"; and one beside a word for an order, invoice, quote, booking, return or form entry in Turkish, English, German, Spanish and French, with "#", "no", "number", "reference", "code" or the like between them or four digits or more. Also "777777 numaralı sipariş" and "the 777777 order". Quotes, bold and capitals around it change nothing. A word of another language goes into its list.
- Free: "3 steps", "order 3 or more", "order 1000 TL", "5000 orders", "#1 choice", a year beside such a word (so an order numbered 2026 is asked about only with "#" or "no"), phone numbers, dates.

## An amount with a magnitude word ("305 bin lira", "$1.5 million")?
- Architect (2026-12-30): number, magnitude word and currency together are one amount, compared by its value, so "305 bin lira" stands where 305.000 TL was read and the other way round. `ws_keeper_magnitudes_in()`, before the plain numbers.
- Turkish, English, German, Spanish, French, with abbreviations (Mn, Mio., Mrd., k€, Md€, $5M), the currency on either side, and in parts ("1 milyon 250 bin TL"). "B" is thousand beside lira, billion elsewhere.
- Without a currency nothing changes: "305 bin ziyaretçi" is no amount. Read so, it opens the same words with a currency (key `m…`), not the digits.
- What was read keeps the key of its bare number too ("305 bin TL" also opens 305).
- A text the reader cannot finish loses no amount: a pattern that gives up (`null`, `false`) is never cast to an empty text. The text stays as it was and `ws_keeper_figures_in()` adds one amount with the key `unread`, which nothing opens. A new pattern there has bounded repeats.
- Not covered: numbers in words ("bir milyon", "1 buçuk milyon"), German "1 Billion" (taken as 1e9).

## Which addresses in plain text?
- `ws_keeper_paths_in()`: `/no-such-page`, also in backticks, and an address without its scheme (`www.nope.example`, `nope.com/a`), asked about like a link.
- A number or an address of a text the reader cannot finish is not lost either: one entry `unread` (a number) or the text's beginning (an address) is asked about.
- Free: "24/7", "and/or", "50 € /month", a `code`, `pre`, `style` or `script` element, a fenced block, one plain word after a space ("Red /blue", and so "See /nope" too).
- The report may also name one a tool gave it, such as a missing page.

## What is not covered?
- The line drawn (coordinator, 2026-12-28): it stops an assistant that is mistaken, not one that hides something, as a run that read words from outside waits for a person anyway. An honest text refused is worse than an odd form let through: five refusals make a run a failed one.
- So these pass: a number of up to three digits beside a word without "no" or "#", a number split by spaces or dots, letters before the digits (INV-2026-0045), a line break between word and number, other words (ticket, shipment, customer), full-width digits, a path of one letter.

## Where does it hold?
- In a change and in the sentences of the report, where such a sentence is left out (`site-keeper-checks.md`). A small number beside a record's word is asked about there too, however many calls the run made.
- The changed record's own number stands, and so does what its text held before. A redirect and a new page address name what is not on the site yet, so they are not asked. A value that is a colour is no number.
- A number from the web stands only with its source under "Sources".

Tests: `tests/site_keeper_proof_test.php` (a refused and a free example of each, by language).
Related: docs/memory/workspace/site-keeper-checks.md
