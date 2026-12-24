---
name: content-translation-mail-fields
description: Links to a ^^field^^ on a page sent as an e-mail in another site language: which addresses the language pass leaves as written, and what a page address with a field in it becomes
module: translate
---

## Why did a link to a field lose its address in a translated e-mail?
- `pg_tr_email()` runs before the fields are filled in (form e-mails, order receipt, gift card and reward e-mails). `pg_tr_rewrite_url()` (`includes/translate/render.php`) took `^^tracking_url^^` for an address relative to the site and wrote `/%5E%5Etracking_url%5E%5E`: the field was never found again and the button opened a page that does not exist (#19949).

## Which addresses does the language pass leave as written?
- One that starts with a field: `^^key_code^^`, `^^link^^?x=1`, and the percent-encoded form the editor may store (`%5E%5Ename%5E%5E`, any hex case).
- One that starts with a condition: `[[^^key_code^^||shop]]`. A page named inside such a condition opens in the site's own language.
- The rule stands in `pg_tr_rewrite_url()`, so links, form actions, pictures, feeds and redirects share it. `pg_mail_page_absolute_links()` ([[mail-page-addresses]]) has the same rule for the `^^` form.

## What about a page address with a field in it?
- It still goes to the language's page: `/order-view?r=^^reference_code^^` becomes `/de/order-view?r=^^reference_code^^`.
- A field in the path stays a field: `/order-view/^^reference_code^^` becomes `/de/order-view/^^reference_code^^`, never `%5E%5E`. Its name may hold a space or a letter outside a-z, and a date format (`%%d/m/Y%%`) may follow it.

## Is the plain-text part concerned?
- No: `convert_html_to_text()` reads the finished HTML, after the fields are filled in, and a plain-text e-mail has no language pass over its addresses ([[translation-plain-text-mails]]).

Tests: `tests/translate_mail_fields_test.php`.
