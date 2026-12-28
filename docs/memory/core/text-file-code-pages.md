---
name: text-file-code-pages
description: Which encoding a text or CSV file that is not UTF-8 is read in: the Windows code page of the site's own language (pg_text_file_encoding()), where it is asked, what an undefined byte does
module: unspaced_text
---

## Which encoding is a file that is not UTF-8 read in?
- `pg_text_file_encoding($bytes, $language)` (`includes/fn/unspaced_text.php`) answers for the whole file, in this order: what the bytes say (below); a two-byte or Thai page told by `pg_csv_country_encoding()`; the one-byte Windows page of the site's own language (`pg_text_code_page()`); Windows-1254; Windows-1252.
- The site's own language is `pg_tr_source_language()`, never the panel language of the person importing: a German accountant of a Polish shop still gets files from Polish computers.
- On an English site, which is also one whose owner never set a language, the store's country (`countries.default_selected`) answers with its first language of `pg_lang_country_languages()` (`pg_text_files_language()`); Montenegro counts as `sr-Latn`. Any other site language wins over the country; a country not in that table changes nothing.
- Pages: 1250 Polish, Czech, Slovak, Hungarian, Slovenian, Croatian, Bosnian, Albanian, Romanian; 1251 Russian, Ukrainian, Belarusian, Bulgarian, Macedonian, Serbian, Kazakh, Kyrgyz, Mongolian, Tajik; 1252 Icelandic, Faroese; 1253 Greek; 1255 Hebrew, Yiddish; 1256 Arabic, Persian, Urdu; 1257 Estonian, Latvian, Lithuanian; 1258 Vietnamese. Every other language stays at 1254, which holds the letters, curly quotes and euro sign of Western Europe too.
- A language written in two alphabets follows its subtag: `sr-Latn` is 1250, `sr` 1251.

## What does a byte with no letter in the page say?
- That the file is not in that page: the next one of the order is tried for the whole file. When none fits, the site's own page is read and the byte becomes U+FFFD.
- No language is guessed from how often a letter comes: a Russian file on a Turkish site is read as 1254. A .csv's preview can be read in any other page from there (`platform/office-csv-character-sets.md`); "Save as data" there reads the file in the page picked ([[csv-read-in-a-picked-set]]). The import forms have the choice too ([[csv-set-on-import-forms]]); so have a supplier feed (`commerce/supplier-feed-character-set.md`) and the API's routes (`encoding`).
- In a two-byte page a broken byte becomes U+FFFD too (PR #20330, `pg_csv_country_utf8()`; before, "?").

## What is believed before it?
- A byte order mark, a set a person picked ([[csv-read-in-a-picked-set]]), valid UTF-8, and the encoding a file starting with a tag names itself in its XML declaration or meta tag (`pg_text_declared_encoding()`, names by `pg_text_set_by_name()`), when all its bytes are letters there.
- A line that is valid UTF-8 inside a file that is not keeps its letters: the page is asked of the other lines alone.

## What does PHP need for it?
- mbstring knows 1251, 1252 and 1254; the others are read by `iconv`. Without `iconv` such a file is read as before, in 1254.

## Who asks it?
- `pg_csv_open()` (every CSV import, the supplier feed's too), the ERP and bank statement imports, short links, notes, the workflow table import, the conversation's text window, Designer documents, the CSV preview, and mail or an HTML-called-.xls with no charset.
- A text window writes back with `pg_text_file_bytes()`: null when a letter has no byte there, never "?" (`workspace/workspace-file-text-encoding.md`).

## Who does not?
- Addresses (`router.php`, `pg_request_uri_utf8()`): the server's own code page, not a file's.
- Web pages read from outside (design import, assistant sources): they follow the browsers' rules.
- The File Manager's Edit File window: shows a note instead (`ui/explorer-file-window-encoding.md`).
