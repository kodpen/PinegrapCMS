---
name: credit-reason-language
description: The reason the software writes on a store credit card (a refund, a referral, converted points): in which language it is stored, what a translated page and cards written before show
module: store_credit_refunds, store_credit_points, referral
---

## Where does the customer read a card's reason?
- My Account's store credit list (built-in templates and the designer widget), the `^^credit_reason^^` field of the store credit e-mails, the API (`GET /customers/{id}/credit`) and the `credit.issued` event. All show `gift_cards.reason` as it is stored.

## Which reasons does the software write, and in which language?
- A cancelled order's refund ("Refund of cancelled order #N") and a return's ("Refund of return request #R of order #N"): `pg_credit_refund_reason()`, in the site's own language (`pg_site_lang()`), whatever language the panel of the member of staff has.
- A referral's reward ("Referral: order #N"): `pg_site_lang()`.
- Converted points ("N reward points converted"): `pg_site_lang($build, true)`: the site's own language, or that of the translated page the customer converts on.
- A reason staff or an API client typed stays in their words.

## What was wrong until #21540?
- Both refund reasons were English literals: a Turkish customer read "Refund of cancelled order #1009" on My Account and in the e-mail.
- The points reason was plain `lang()`, which speaks the panel's language on a page in the site's own: a Turkish site with an English panel stored it in English.

## What about translated pages and older cards?
- The text is worded once, when the card is written. A page in another language shows it as stored; a kind worded at each reading would need the order's number in a column of its own.
- Cards written before keep their text. No code looks a card up by its reason: a refund is found by the card's id, a referral by its note line.

## What must a new reason do?
- Be worded in `pg_site_lang()` and stand in every shipped pack ([[customer-mails-every-pack]]); `tests/store_credit_reason_language_test.php` asks both.

Related: docs/memory/commerce/store-credit-refunds.md, docs/memory/core/reader-language.md
