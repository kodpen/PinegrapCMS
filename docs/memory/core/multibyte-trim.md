---
name: multibyte-trim
description: trim() with "–", "·" or "“" in its list, and \R, \v, \h in a pattern without u, take a byte of another letter; pg_trim_letters() and what to write instead
---

## Why not rtrim($text, " ,;:-–—")?
- The trim family takes its list as single bytes. "–" (E2 80 93) and "—" (E2 80 94) put E2, 80, 93 and 94 on it, so the last byte of any character that ends in one of them goes too: Cyrillic "р" (D1 80), Japanese "ん" (E3 82 93), Chinese "一", Hebrew "ה", "✓", emoji such as 🚀. What is left is broken UTF-8.
- Turkish letters (ç ğ ı İ ö ş ü) end in none of those bytes, so a test with Turkish text alone passes.

## Why does it show up as an empty answer?
- Broken UTF-8 fails late and quietly: `json_encode()` returns false (`encode_json()` in api.php's `respond()` sends an empty HTTP 200 body), `h()` returns '', and PHP 7.1 has no `JSON_INVALID_UTF8_SUBSTITUTE` to fall back on.

## What to write instead?
- `pg_trim_letters($text, ' ·', 'both'|'start'|'end')` (`includes/fn/core.php`): trim() with a list of whole letters; a text that is not UTF-8 comes back as it is. For a class (`\s`, `\p{P}`) a pattern with the `u` modifier. A list of ASCII characters only is safe in trim().
- `tests/core_test.php` refuses a trim() whose list holds a letter of more than one byte.

## Which escapes of a pattern read a byte of a letter?
- Without the `u` modifier `\R` and `\v` match byte 0x85, the second half of "х", "Å" and "ą"; `\h` matches 0xA0, the second half of "à", "Š" and "Р". `\s` and `\w` match no byte over 0x7F. Write `/\r\n|\r|\n/` for lines and `\x0B` for the vertical tab, or add `u` where the text is surely UTF-8 (a broken one gives null).
- In a class `\v` is the line feed as well: `[ \t\v]` folds line ends too.
- `tests/workspace_file_edits_test.php` refuses the three in a `preg_*()` literal without `u`.

## Where did it bite?
- "Write with AI" (`pg_ai_write_cut()`, includes/fn/ai_write.php): a draft or a context text cut just after a word ending in "р", "ん" or an emoji. The endpoint answered with 0 bytes, the panel said "The draft could not be fetched. Check the connection and try again.", and Pinegrap AI had already taken a draft from the daily quota and written the activity line. Fixed with the regex above (#744); cases in `test_ai_write_cut()`.
- The "·" between two facts and the "–" after a task's title, and `\R` / `\v`: `texts-cut-in-the-middle-hunt.md`.
