---
name: broken-letters-from-outside-hunt
description: Bug hunt of texts that are not UTF-8 when they reach the site (2027-01-01): forms, webhooks, feeds, imports, calendars, mails; the one reader, what was fixed, clean and left
module: outside_text
---

## What happens to a text with a broken letter?
- `json_decode()` and a pattern with the `u` modifier answer null, an XML reader stops, `h()` prints nothing. MariaDB 10.11 stores "?" for each broken byte (measured on a sandbox). MySQL was not tried.

## Which function reads a text from outside?
- `includes/fn/outside_text.php`, loaded by its callers and never by `functions.php`.
- `pg_outside_text()`: a text wholly in a code page is read in the page of the site's language, a line of it that is UTF-8 stays. A UTF-8 text with a damaged letter keeps its other letters and gets U+FFFD there, also when its last letter is cut. The two are told apart by counting: a code page when the broken bytes are more than twice the whole letters.
- `pg_outside_json()`, `pg_outside_answer()`: a JSON body; half an emoji written as `\ud83d` too, which `json_decode()` refuses as well. A body that is no JSON keeps its bytes.
- `pg_outside_file()`: a file in its place, in parts; `pg_outside_xml()`: an XML text. An XML that says another set is left to its reader.

## What was fixed?
- Every form, address and cookie, and an uploaded file's name: `pg_request_fields_utf8()` in `init.php`, after a long form is completed and before the firewall. "Gül Şahin" in Windows-1254 was stored as "G?l ?ahin", and a form shown again had an empty box. A field whose name holds "pass" or "token" keeps its bytes. The external API, MCP and OAuth are left out: the API refuses such a field itself.
- A service's answer (`api_http_request()`, `api_http_request_many()`) and the webhooks of marketplaces, carriers, mail services, WhatsApp and the flows' web address. A WhatsApp message with one broken letter was answered 200 and lost. A signature is checked over the bytes as sent.
- A supplier's XML or JSON feed: one broken letter gave no record at all.
- Content import (`import.php`): a WordPress export gave no article, a WooCommerce CSV in Windows-1254 lost its letters. The file is mended when it is kept.
- Calendars read from an address (`ws_ical_vevents()`): mended after the folded lines are joined, as a line may end inside a letter.
- Aras: an answer with a broken letter was read as no answer.

## What was tried and is clean?
- CSV readers (`pg_csv_open()`): a broken line among UTF-8 lines is read in the country's page, the rows after it come in.
- `pg_mail_parse()`: raw 8-bit sender, subject and attachment name, a body labelled UTF-8 with broken letters.

## What was only read?
- Shipment import (its own fallback), short links, the payment services' callbacks (signed over ASCII fields), `api.php` (only the site's own scripts post to it, always UTF-8), the webhook readers of carriers and mail services.

## What is left?
- An answer read by `pg_curl_run()`: `includes/fn/update.php` is not touched before 2026.11.0 is out, as a load missed there leaves a site unable to update itself. The mend goes in after the release.
- An XML or JSON supplier feed wholly in a code page that names no set is refused as broken, as before (`commerce/supplier-feed-character-set.md`).
- An Evernote file with a broken letter is refused with its line; names inside a ZIP (`zip-import-hunt.md`); e-invoice XML, which is signed.

Tests: `tests/outside_text_test.php`

Related: docs/memory/core/text-file-code-pages.md, docs/memory/api/api-response-json-encoding.md, docs/memory/core/csv-line-endings.md
