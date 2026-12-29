---
name: second-language-visitor-hunt
description: Bug hunt of a guest, a buyer and a member who never leave a site's second language (2026-12-29, #23262): what was fixed, what read clean, what cannot be translated
module: translate
---

## Which story was walked?
- A Turkish site with German and Arabic, designed store and café pages beside classic ones, every stored text given a marked translation, read as a guest, a buyer and a member; the shop's main pages in a browser at 1,440 and 390 px.

## Which rule holds for a sentence that names a record?
- `pg_tr_finalize()` swaps a text or an attribute that stands alone. A name joined into a sentence, a label or an option is no stored text any more: put it through `pg_tr_data_text()`, a form field's label through `pg_tr_label()`, before it is joined.
- Both return the text as it is in the source language and in the panel, and leave a translated text alone.

## What was fixed?
- Messages in German named the product in Turkish: "not currently available" and the cart's notices (minimum, maximum, stock, bundle parts, pre-order, event places, returns, access sale).
- A signed-in member who opened the sign-in or registration page in `/de/` landed on the Turkish account page (`send_user_to_login_home()`); two classic pages sent their guest to a screen in the source language ([[translation-sign-in-redirects]]).
- Pick lists of products (`<option>`: product page, order form, quick add) offered the source names and out-of-stock words.
- "{field} is required." of a product's form named the field in the source language.
- `aria-label`s of quantity, amount, remove and return boxes, and the refused rows of an order form, a pasted list and a shipping address. A cart row's remove link with words of its own is named by `^^__item_label_name^^` ([[cart-remove-link-name]]).

## What read clean?
- Lists, filters, sorting, attributes, bundle parts, offers, payment and shipping names, countries, checkout errors, order page, dates, numbers and currency, 404 and maintenance pages, cookie banner.
- Title, description, share card, JSON-LD, canonical, hreflang and sitemap; every account page with its saves and refusals; contact and newsletter forms with their first mails; a whole booking (choose, confirm, manage, cancel) with both mails.

## Which names can the panel not translate?
- Everything the owner writes on a classic page: its texts, title, description, layout and menu. Only pages of Page Design Studio are in the translation.
- Calendar names, arrival date names, the organisation's name, the site's default meta description, the site's name in RSS titles, US state and time zone names, a page's comments label, the date format of the blog cards, a product's unit ("/ kg").

## What was left?
- A reply to a contact request, a back-in-stock mail and a booking reminder come in the site's source language: the reader's language is stored nowhere, which takes a column ([[reader-language]]).
- `aria-label`s in `includes/templates/` (classic order form, express order, cart): the layout converter reads those files and drops a value whose expression changes (`tests/layout_convert_test.php`).
- `.ics` files stay in the source language.
- Not walked: class and event registration in the classic checkout, a posted blog comment or review, product options sent as files. An order's own mails and papers were another hunt's.

Tests: `tests/second_language_visitor_test.php`.

Related: docs/memory/core/translated-site-visit-hunt.md
