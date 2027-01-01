---
name: supplier-feed-character-set
description: Which character set a supplier feed is read in: mark, the form's choice, UTF-8, the Content-Type (ISO-8859-1 is not believed), the guess; made UTF-8 once per pull
module: supplier_feed, supplier_feed_screen, supplier_feed_sync, unspaced_text
---

## In which order is a CSV feed's set decided? (#20802)
- 1. a byte order mark; 2. the feed's own "Character set"; 3. valid UTF-8; 4. the `charset` of the answer's Content-Type; 5. the guess from the site's language (`core/text-file-code-pages.md`). `pg_supplier_feed_text_ready()`.
- The Content-Type is no pick: a file that cannot be in the set it names is guessed as before, nothing is refused. `$read['source']` is `answer` when it decided.
- Redirects are not followed (`api_http_request()`), so the headers are those of the one answer.

## Why is ISO-8859-1 (latin1, ASCII) in a Content-Type not believed?
- Servers add it to every text file when nobody set one up. Its bytes fit nearly every Windows page, so a Turkish, Polish or Russian feed the guess reads right would come out wrong, its headings too, and a running feed would be paused for missing fields. `windows-1252` is believed. `pg_supplier_feed_answer_set()`.
- Another wrong set that fits the bytes (Windows-1251 for a Turkish file) is believed; the way out is the form's choice.

## How does every part of a pull read in the same set?
- The downloaded file is turned into UTF-8 in its place, once, before its first record; the cursor's offsets count in that file. Before, each step of 500 records decoded the whole file again.
- The copy is written beside it (`.utf8`) and renamed: with a full disk the download stays and the error is `write`.

## What of XML and JSON feeds?
- An XML feed that names its set in its declaration is read by it, whatever the server or the form says. One that names none and is not UTF-8 was refused as broken; the Content-Type's set is used for it, and for such a JSON feed. Nothing is guessed for them, and a pick is not used.
- A UTF-8 feed with a letter cut in two is read: the letter becomes U+FFFD and every record comes in (`pg_supplier_feed_mend()`, `core/broken-letters-from-outside-hunt.md`). Before, no record of it did.

## Where is the choice kept?
- "Character set" on Edit supplier feed, card Feed (`pg_csv_set_field()`), in the `mapping` JSON: `encoding`, and `set`, what the last reading of the fields read ("Read as …" under it). No column.
- Another choice reads the feed again on Save, as its headings may change; the fields then wait for a Save. A choice the feed cannot be in is refused with the line, the feed keeps the one it had, and the form shows the one tried. A pull or a test pull that meets it later stops with the same sentence, before any record.

## Which names does a server or a file say a set by?
- `pg_text_set_by_name()` (`includes/fn/unspaced_text.php`), the one map, also for an XML declaration or a meta tag. ISO-8859-2 and ISO-8859-15 are not in it: their letters stand at other bytes than in 1250 and 1252.

Tests: `tests/csv_set_of_feeds_and_api_test.php`
