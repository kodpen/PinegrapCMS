---
name: texts-cut-in-the-middle-hunt
description: Bug hunt of texts cut in the middle of a letter and the answers they empty (#24234, 2027-01-01): the five families fixed, how the cuts were looked for, what ran clean, what was not tried
---

## What was fixed?
- The search index and a cell of an HTML table (.xls, .html): `\v` without `u` took half of "х", "Å", "ą". A search for "мех" found 0 of 27 indexed rows. A page indexed before is right after the next full pass of the search index job.
- `trim(…, ' ·')` and `trim(…, " \t-–—:,")`: a word ending in "з" or "р", a text beginning with "£" or "€". Seen in `/task Купить сахар`, refused as a task without words, the # list's order and document lines, the counter's invoice line (a name ending in "з" printed nothing). Now `pg_trim_letters()` (`multibyte-trim.md`).
- `\R` without `u`: the title of a note without one, a Markdown file's preview, a message's tables, the base rates of a shipping method on a change card.
- Error texts kept for later, cut by 255, 300 or 500 bytes: webhook, push and chat queues, ad conversions, the accounting service, the storage's last test and failures, the cloud backup's sentence, the licence answer. Cut by letters now.
- A body with half an emoji (`"\ud83c"`): a screen cuts by UTF-16 units and `json_decode()` refuses all of it. `api.php`, `booking_slots.php` and `image_editor_api.php` drop the half letter and read the rest (`pg_json_whole_letters()`).

## How were the cuts looked for?
- A copy of the software in which `substr()`, `trim()`, `json_encode()`, `htmlspecialchars()`, `preg_replace()` and `mysqli_query()` were replaced by twins that log the caller when a whole text comes out broken; the showcase data with 334 text columns filled with Turkish, Russian, Japanese and emoji texts, each row begun 0 to 3 letters later. It names the line at once, where a reader of the code meets hundreds of harmless cuts.

## What ran clean?
- 1,862 addresses of the panel and the site opened as an administrator: no broken byte and no "�" in a page. 1,518 calls of 506 read and write actions of `api.php`, and the scheduled job: nothing but the faults above.
- The unit tests under the same twins: what was left are bytes compared, not kept.
- A broken byte cannot be stored: every text column is utf8mb4, and MariaDB 10.11 writes "?" for each broken byte (strict mode refuses the row). So an endpoint's bare `json_encode()` meets one only from a text cut or read in the same request, and the endpoints were left as they are.

## What was only read?
- The lines of a calendar file (`pg_ics_fold()`), mail names and subjects, SMS, WhatsApp, Slack, Teams and Telegram texts, carriers and marketplaces: cut by letters. An answer that arrives in blocks is joined before it is read (`api_http_take_chunk()`). File names are ASCII before they are cut.
- A log read from its end (`pg_site_log_error_lines()`, `pg_ops_read_tail()`) drops its first, cut line.

## What was not tried?
- A real answer of an outside service, a sent e-mail or push message, MySQL 8, the designer's own texts cut by a script (their boxes carry `maxlength`), a family emoji cut in two (it draws as its parts).
- The Site keeper's files and the Site API's own fields (other PRs).

Related: docs/memory/core/multibyte-trim.md, docs/memory/api/api-response-json-encoding.md
