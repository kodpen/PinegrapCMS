---
name: site-keeper-shown
description: The Site keeper is given a form record visitors read (an article, a post) whole, and cannot change a field it is not given; what the second check is not shown (site_keeper_shown.php)
---

## Why is an article read whole?
- An article is a form record, and renewing one is a change of its record (`site-keeper-articles.md`). A text cut at 600 characters or with "[covered]" in it would be written back so.

## Which record, and which answers?
- The site says it, for somebody who is not signed in: a record page of its own open to everybody (`api_form_record_page()`) and the record live on it (`api_form_visible_ids()`: complete, the view's filters, its dates). For members, for its sender alone, a draft or a later date: as any other form record (`site-keeper-customers.md`).
- The answers the page's design draws (`api_form_frame()`'s parts). A classic form item view page has no such list: all but the types e-mail address and file upload, and one whose type could not be read.
- Never a field for office use only or one that fills a contact.
- Whose words it is says `site-keeper-site-text.md` alone, by the record's number and before it is read: only what staff or the keeper wrote is not from outside.
- A draft the same duty wrote and nobody touched since (`ws_keeper_own_draft()`) is on no page yet and comes whole too, every field: else a later run would put it on the site unread.

- Its texts by id (`translations`, which `write_translation` asks for) come for the same fields: a use `r<record>:<field>` of `translation_uses` names its field (`ws_keeper_shown_texts()`). They were dropped once, so no post reached a second language (#22936).

## What can it not change?
- A field it is not given: `ws_keeper_change_not_given()`, asked in `ws_keeper_unread_refused()` before the other questions. A new record replaces nobody's words and is not asked; what an action takes and nothing stores (a refund's amount) is no such field.
- Of a form record's `answers` and `files` a refused name is answered alike, with the names the run may set (at most 30, then a count), or that it may set none: `ws_keeper_field_refused()`, asked first, letter for letter. A value that is no JSON object is told the shape. A new such refusal uses it.
- Nor write a translation of a text it is not given: the refusal names "text <id>".
- Orders and contacts are in no area of a permission, so the gate alone keeps them as they are; this rule holds if one ever is.

## What of the second check?
- It gets those fields as "changed" without their text, of a new contact too, and such a change waits for a person: `unseen`, before a verdict is looked at (`ws_keeper_held_why()`).
- The check is shown what the keeper itself is given, a translation's texts included. A change of a form record keeps every answer before and after, one of a translation every text by its id: `ws_keeper_second_fields()` leaves those that differ, one taken away with null after it (a market's price), so an unchanged one is neither shown nor taken for a change.
- The duty of the job goes along, so it is shown the text of that duty's own draft. Such a change gets there only with the duty's switch for words from outside; without it `own` holds it before.

## What was tried?
- Sandbox, stand-in provider, a magazine design (confirmed 2, 2026-12-28): a body of 2,837 bytes with a phone number read, renewed, applied by a person and read back the same byte for byte; a note to the editors, which the page does not draw, neither told nor changeable; with the page for members or private, the record not complete, dated 2099 or not live: nothing told, nothing changeable. HTML is cleaned on saving as ever: a bare `&` becomes `&amp;`.
- With the site's own words told apart (confirmed 1, 2026-12-28): a staff article renewed by the run alone, one a visitor sent left to a person, its own draft read whole in a later run and published by it.

Tests: `tests/site_keeper_shown_test.php`.
Related: docs/memory/workspace/site-keeper-second.md, docs/memory/api/api-form-record-view.md
