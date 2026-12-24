---
name: text-file-code-pages
description: Which encoding a text or CSV file that is not UTF-8 is read in: the Windows code page of the site's own language (pg_text_file_encoding()), where it is asked, what an undefined byte does
module: unspaced_text
---

## Which encoding is a file that is not UTF-8 read in?
- `pg_text_file_encoding($bytes, $language)` (`includes/fn/unspaced_text.php`) answers for the whole file, in this order: a two-byte or Thai page told by `pg_csv_country_encoding()`; the one-byte Windows page of the site's own language (`pg_text_code_page()`); Windows-1254; Windows-1252.
- The site's own language is `pg_tr_source_language()`, never the panel language of the person importing: a German accountant of a Polish shop still gets files from Polish computers.
- Pages: 1250 Polish, Czech, Slovak, Hungarian, Slovenian, Croatian, Bosnian, Albanian, Romanian; 1251 Russian, Ukrainian, Belarusian, Bulgarian, Macedonian, Serbian, Kazakh, Kyrgyz, Mongolian, Tajik; 1252 Icelandic, Faroese; 1253 Greek; 1255 Hebrew, Yiddish; 1256 Arabic, Persian, Urdu; 1257 Estonian, Latvian, Lithuanian; 1258 Vietnamese. Every other language stays at 1254, which holds the letters, curly quotes and euro sign of Western Europe too.
- A language written in two alphabets follows its subtag: `sr-Latn` is 1250, `sr` 1251.

## What does a byte with no letter in the page say?
- That the file is not in that page: the next one of the order is tried for the whole file. When none fits, the site's own page is read and the byte becomes U+FFFD.
- No language is guessed from how often a letter comes: a Russian file on a Turkish site is read as 1254. The way out is to save it as "CSV UTF-8" or UTF-8, which is always read right.

## What is believed before it?
- A byte order mark, valid UTF-8, and an encoding the file names itself (an XML declaration, a meta tag).
- A line that is valid UTF-8 inside a file that is not keeps its letters: the page is asked of the other lines alone.

## What does PHP need for it?
- mbstring knows 1251, 1252 and 1254; the others are read by `iconv`. Without `iconv` such a file is read as before, in 1254.
