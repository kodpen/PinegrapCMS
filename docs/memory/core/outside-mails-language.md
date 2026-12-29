---
name: outside-mails-language
description: The language of an e-mail to an affiliate, a member or a person who asked about their data: pg_outside_mail_lang(), what the software knows about them, and every email() call to an outsider
module: outside_mail_language
---

## Which language does an e-mail take when it is about no order?
- The person's own where the software knows it, else the site's source language; never the panel's or the job's. An order's e-mails keep `pg_order_mail_lang()` ([[reader-language]]).
- `pg_outside_mail_language()` asks in this order: the page they wrote from; their latest placed order, by contact, account or billing address (its `legal_acceptance`: no `pg_lang` is the source language, a null one or no acceptance says nothing); `erp_accounts.language` of the contact; the source language. One no longer served is passed over.
- `pg_outside_mail_lang($person, $build)` holds it for the builder; `email()` stays outside, so its log lines are the panel's. Dates, figures and direction follow the held language; a rate goes through `pg_outside_mail_percent()`.
- `pg_outside_mail_account_lang($role, $build)`: a mail an account asked for itself; staff (role below 3) keep their request's language.
- A language with no wording of its own (Arabic) gets the software's words in English, the site's page in its translation ([[software-text-in-site-languages]]).

## What does a personal data request keep?
- The page's language, in the `language` of its `create` audit line, when the page was a translated one. `pg_privacy_request_language()` reads it before an erasure takes the orders away.
- The Answer box is drafted in that language and carries its `lang` and `dir`; a line under it names the language when it is not the panel's.
- The link in the mail carries `pg_lang`, so its page opens in the same language.

## Which email() calls to an outsider were read?

| Call | Reader | Language |
|---|---|---|
| `pg_affiliate_approve()` | affiliate | theirs (was the panel's) |
| privacy answer, "Send a new link" | requester | theirs (was the panel's) |
| privacy proof mail, `pg_eap_send()` | visitor | page's, else site's |
| `email_a_friend.php` | visitor's friend | page's, else site's |
| membership confirmed by staff | member | the form's (`membership_activations.data`), else theirs |
| expiry warning | member | theirs (was the job's) |
| password reset, passkey code | account | staff: request's; others: page's, else site's |
| event tickets (`pg_event_tickets_order_mail()`) | buyer | the order's, else the site's (was the panel's) |
| `pg_order_complete()`'s other mails, a form's copy to its sender | buyer, sender | none held for the source language: built-in words in the panel's (#20179) |
| accountant's pack, operator's notices, note code, mail test | staff's side | the panel's |
| cancellation, returns, stock notice, programmes, prototypes; ERP papers | reader | right already |
| campaigns, form replies | contact | somebody's own words |
| `pg_referral_mail_reward()` | customer | theirs (was the request's) |
| designed welcome and reset pages (`widgets_account.php`) | account | staff: request's; others: page's, else site's (was the request's) |
| `affiliate_sign_up_form.php` | affiliate | theirs, the page's first (was the request's) |
| `import_users.php` "New Account" | account | staff: the panel's; others: site's |
| `pg_account_address_tell_old()` | account | staff: the panel's; others: theirs |
| `pg_fs_send_confirmation()` | subscriber | theirs, the page's first (was the request's) |

## Do a mail's links open the page in its language?
- The reset link does since #22687 (`/de/set-pass`), as the address proof did. In the site's own language there is no folder: `pg_tr_active()` is false while it is held.

## How is a new call caught?
- `tests/outside_mail_language_test.php` lists every function that calls `email()` and `lang()` without a language holder. A new one fails until it has a holder or a line there.

Related: [[reader-language]], [[account-and-reward-mails-language]], [[privacy-request-answer]], [[affiliate-welcome-mail-link]]
