---
name: translation-automatic-mails
description: The subject and plain-text body of an automatic e-mail (an enabled campaign profile) in the site translation: which are offered, when they are read, where they are drawn
module: translate, email_campaign_profiles, mail, campaign_present_text
---

## Which words of an automatic e-mail are translated?
- The subject and, for a plain-text profile, the body of an enabled campaign profile whose e-mail can be about an order: the order, subscription and "Access Ends Soon" actions. Owner type `campaign_profile`, group "Automatic e-mails" (`mails`) on the Translations screen.
- The body of an HTML profile is a page: it uses that page's translations, only its subject is offered here.
- A profile of another action (booking, store credit, event reserved, form submitted, joined a group, campaign sent) is not offered: its e-mail names no order, so a translation would never be used.

## Is there a column or a rule of its own?
- No. It is the way of the other plain-text e-mails (`translation-plain-text-mails.md`): one whole `text` string (`pg_tr_plain_segments()`), drawn with `pg_tr_text()` before a field is filled in.
- `pg_tr_result_check()` refuses a translation that lost or changed a `^^field^^`, a `[[`, `||` or `]]`; line breaks stay.
- A source text changed later is another string: pending again, and the shop's own text goes out until it is translated.

## When are the profiles read?
- With every read of the site ("Scan for new texts", "Update translations").
- One profile at once when it is saved (screens, API, first-day setup), imported, deleted, or switched off because it became a flow (`pg_email_campaign_profile_texts_read()`). A profile that is off keeps no uses, so its words are not sent to an engine; its translations stay for the day it is on again.
- The words stand on no page, so a pending one is not counted under "Keeping pages out of search" (`pg_tr_screen_blocking_records_sql()`).
- A save by somebody signed in opens the job of a language set to translate on save, as a product's save does.

## Where is the translation drawn?
- `pg_auto_campaign_words_translated()`, called by `create_auto_email_campaigns()` for a new mail and by `pg_campaign_present_text()` for the refresh of a waiting one, both inside the order's language (`order-campaign-mails-language.md`).
- Without a translation, in the site's own language, or for an e-mail about no order, the row comes back as it is.

## What stays in one language?
- Campaigns written by hand, flows, and e-mails about no order: a contact carries no language. The four booking e-mails alone follow the customer while they keep their built-in words (`commerce/booking-mail-profiles.md`).

Tests: `tests/translate_automatic_mails_test.php`.

Related: docs/memory/core/translation-plain-text-mails.md, docs/memory/commerce/order-campaign-mails-language.md, docs/memory/commerce/access-ending-mails.md
