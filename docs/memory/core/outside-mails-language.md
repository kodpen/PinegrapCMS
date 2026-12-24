---
name: outside-mails-language
description: The language of an e-mail to an affiliate, a member or a person who asked about their data: pg_outside_mail_lang(), what the software knows about them, and every email() call to an outsider
module: outside_mail_language
---

## Which language does an e-mail take when it is about no order?
- The person's own where the software knows it, else the site's source language; never the panel's or the job's. An order's e-mails keep `pg_order_mail_lang()` ([[reader-language]]).
- `pg_outside_mail_language()` asks in this order: the page they wrote from; their latest placed order, by contact, account or billing address (its `legal_acceptance`: no `pg_lang` is the source language, no acceptance says nothing); `erp_accounts.language` of the contact; the source language. A language the site no longer serves is passed over.
- `pg_outside_mail_lang($person, $build)` holds it for the builder; `email()` stays outside, so its log lines are the panel's. Dates, figures and direction follow the held language; a rate goes through `pg_outside_mail_percent()`.
- `pg_outside_mail_account_lang($role, $build)`: a mail an account asked for itself; staff (role below 3) keep their request's language.
- A language with no wording of its own (Arabic) gets the software's words in English, the site's page in its translation ([[software-text-in-site-languages]]).

## What does a personal data request keep?
- The page's language, in the `language` of its `create` audit line, when the page was a translated one. `pg_privacy_request_language()` reads it before an erasure takes the orders away.
- The Answer box is drafted in that language and carries its `lang` and `dir`; a line under it names the language when it is not the panel's.
- The link in the mail carries `pg_lang`, so its page opens in the same language.

## Which email() calls to an outsider were read (2026-12-24)?

| Call | Reader | Language |
|---|---|---|
| `pg_affiliate_approve()` | affiliate | theirs (was the panel's) |
| privacy answer, "Send a new link" | requester | theirs (was the panel's) |
| privacy proof mail, `pg_eap_send()` | visitor | page's, else site's |
| `email_a_friend.php` | visitor's friend | page's, else site's |
| membership confirmed, expiry warning | member | theirs (was the request's, the job's) |
| password reset, passkey code | account | staff: request's; others: page's, else site's |
| orders, tickets, returns, stock notice, programmes, prototypes | buyer, applicant | right already |
| ERP invoice, quote, purchase order, reconciliation, overdue | account | right already |
| campaigns, form replies | contact | somebody's own words |
| `pg_referral_mail_reward()` | customer | wrong: the request's |
| designed welcome and reset pages (`widgets_account.php`) | account | wrong: the request's |
| `affiliate_sign_up_form.php` | affiliate | wrong: the request's |
| `import_users.php` "New Account" | account | wrong: the panel's |
| `pg_fs_send_confirmation()` | subscriber | wrong: the request's |

## How is a new call caught?
- `tests/outside_mail_language_test.php` lists every function that calls `email()` and `lang()` without a language holder. A new one fails until it takes a holder or a line there says who reads it.

Related: [[reader-language]], [[privacy-request-answer]], [[affiliate-welcome-mail-link]]
