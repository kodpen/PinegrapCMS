---
name: email-a-friend-hunt
description: The bug hunt of Email a Friend (2026-12-06, PR #14015): five faults fixed in email_a_friend.php and its screen, what was read clean and what was left
---

## Which area was hunted?
- `email_a_friend.php`, `get_email_a_friend_screen_content.php` and `pg_eaf_*()` in `includes/fn/forms.php`; tests in `tests/email_a_friend_test.php` and `tests/email_a_friend_limit_test.php`.

## What did the hunt fix?
- A page in a private or membership folder sent for anyone who posted to the handler: the handler asks for the page before anything else, and one the visitor may not open is "not found", as a number of no page is (`platform/page-number-in-request.md`).
- A field posted as a list (`recipients_email_address[]=`) stopped the request with a TypeError in `validate_email_address()`: `pg_liveform_single_values()` turns every field into "not given" first.
- A mail `email()` could not send led on to the "sent" page: the visitor now returns to the form with "The e-mail could not be sent. Please try again later."; `email()` logs the cause.
- On an alias or www. host the screen showed the page's link but the mail carried the home page. `pg_eaf_link_url()` is the one rule for both: a link on the configured or the request host is moved onto `HOSTNAME_SETTING` and keeps its path; another host, a scheme other than http/https, or white space gives the home page.
- The log lines read `$_SESSION['sessionusername']` unguarded and logged "Undefined array key" for each signed-out visitor.

## What was read clean?
- CSRF (`validate_token_field()`), the CAPTCHA, the ten-a-day limit counted before the mail (`waf/form-submission-limits.md`), one recipient plus an optional copy to the sender.
- No header injection: addresses pass `validate_email_address()` (no CR, LF or comma), PHPMailer strips line breaks from the subject, the sender is only Reply-To; the mail is plain text, so the visitor's message carries no live HTML.
- The screen escapes the link and its fields; errors and notices go through liveform.

## What was seen and left?
- On a shopping cart or express order page the screen adds the visitor's order reference code (`r=`) to the link, so the friend opens the same cart. Kept as the product's cart sharing; not changed by a hunt.
