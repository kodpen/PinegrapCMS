---
name: page-cache-record-address
description: Page cache on a news site (#19354 A, B): a session with only an unsent form's CAPTCHA stays anonymous; a public record's own address (?r= alone, or its name) is kept, by our file cache only
module: page_cache, auth
---

## Does looking at a page with a form end the cache for the visit?
- Not any more. Drawing a form's CAPTCHA writes `software.form_captcha` and `software.liveforms`; `pg_page_cache_session_captcha_drawn()` lets both pass while they hold only the question, the fake answer and an empty answer box, or a form its renderer emptied (comments, sign-up), which the question's own `form` entry names. A question without `liveforms` passes too (`page-cache-form-values.md`).
- Before, one look at the front page of a news site set `pg_nc` and every later page of the visit was drawn anew.
- Personal as before: a field typed, an error, a notice, a cart, a sign-in, a currency. Sending any form with a CAPTCHA sets `software.form_sent` (`validate_captcha_answer()`, `pg_form_captcha_check()`), so the visit stays personal after it, also when nothing else is left in the session.
- The page that prints the question is never kept: `pg_form_captcha_issue()` calls `pg_page_cache_personal('captcha')`, beside the `token` rule.

## Which address of a record is kept?
- Its canonical one, letter for letter (`pg_page_cache_record_own_address()`): `/article?r=CODE` with no other parameter, or `/article/<name>` where the form has pretty URLs. Under a language path it is one more copy. So a record has one copy a language, and made-up addresses fill nothing.
- Refused with `query` as before: another case, an encoded letter, a part after the name, `r[]=`, a second parameter, `?r=` of a record that has a name, `r` on a page that shows no record. A 404 is never kept.
- A name under the page was not kept before either: the page lookup puts the code into `$_GET['r']`.

## Which records count as shown to everybody?
- `pg_visitor_record_landing()`: a public folder, a page that is not noindex, a record view that is public and compares nothing with the viewer, a complete record its filters let through (a planned date, a status). The gate's other rules hold as for any page.
- Not kept: a classic form item view behind a list's address (`PRETTY_URL_PATH`), and the home page's own record.

## What does a kept record page send?
- `Cache-Control: private, max-age=0`, drawn or from the copy (`record` in the copy's first line): no CDN or proxy keeps it. A proxy that keys on host and path, which the guide allowed while no query was ever kept, would answer one article with another.

## What makes it old?
- The generation number, as for every page (`page-cache-invalidation.md`): the record saved, renamed or deleted, a comment approved or deleted, its page put in the Recycle Bin or restored. A planned article answers 404, so it opens at its minute; lists wait for the general job (`record-live-time.md`).
- Views are counted by the beacon; "most read" follows after the lifetime.

## Which pages of the templates gain, and which wait?
- News Portal: the article (131 queries to 10) while a comment needs a sign-in. Magazine: not its article, which carries the newsletter form. Both: the other pages, after a page with a form was looked at.
- Still drawn each time, since a form token is on them: both front pages' and News sections' newsletter form, contact, newsletter, an article with comments open to guests. Keeping those is option C of #19354 (the token and the CAPTCHA fetched by script): decided for after the release (`page-cache-starter-sites.md`).

Tests: `tests/page_cache_news_site_test.php`. Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/page-file-cache.md, docs/memory/platform/page-cache-own-address.md
