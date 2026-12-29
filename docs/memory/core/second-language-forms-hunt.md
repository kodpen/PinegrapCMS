---
name: second-language-forms-hunt
description: Bug hunt of forms, event registration, comments, quote and withdrawal pages in a second site language (2026-12-29): a product's questions, labels with a star, sign-in screens
module: translate, forms, cart_quotes, event_ticket_only, widgets_order_told, core
---

## What was walked?
- On a sandbox in German: an event with two ticket kinds and guests' questions, sold out, waiting list, classic and express checkout, receipt, ticket, calendar file, My Account; blog comment, product question and review with refusals, approval words and staff mails.
- Also in German: a job form with file and signature, catering request, survey, newsletter, mail preferences, quote page, withdrawal, copy of the personal data with the link of its proof mail, the unsubscribe card of a guest, a signature drawn with the mouse, its receipt and the staff's view.
- In Arabic at 390 px: event page, both carts with guests' questions, a form, the product page. They stand right to left and nothing runs over the edge.

## What was fixed?
- What a product asks in the cart was hardly offered for translation: the form's title never, its fields only by a whole scan, all of them under a form with no page. They are read with their product (`pg_tr_product_form_segments()`, owner type `product_form`), and saving a field starts the product's "Translate on save".
- "Shirt size*" and "Guest details (1 of 2)" are one text on the page and found no translation: `pg_tr_ended_text()` looks the text up without the star or the count, and writes the count in the page's language.
- The quote's page named its products, the withdrawal page an event and its place, in the source language.
- On the quote's page the "Choose a date" link of a ticket without its date opened the source page: that script draws its own page, so no pass rewrites its links. `pg_event_ticket_only_url()` gives the address in the page's language.
- "Ihr(e) bewertung": a comment label inside a sentence was put in small letters in every language. `pg_comment_label_in_sentence()` leaves German as it is and knows the Turkish I.
- Screens of the software directory drawn on a page of the site (sign-in, sign-up, password, profile, address book, mail preferences, affiliate) went out with `lang="en"` and forms without `pg_lang`: `pg_page_type_screen_page()` finishes them, a mail body stays as drawn.

## Why an owner type of its own?
- The shop's search reads the translated texts of `product`: with its questions there, a search for "lunch" would find every course that asks about lunch.

## What is meant to be so?
- A custom layout's own words, "10:00 AM" and the `.ics` file stay in the source language; the comments label of a page has no translation field.
- The sender's language is stored nowhere, so a later mail to a thread's watcher goes in the site's language, as the back-in-stock mail does; their links open the source pages.
- Arabic has no software language file: the software's own words read English there.

## Tests?
- `tests/second_language_forms_test.php`, `tests/event_ticket_only_test.php`.

Related: docs/memory/core/content-translation-uses.md, docs/memory/core/content-translation-owner-save-jobs.md, docs/memory/core/translated-site-visit-hunt.md
