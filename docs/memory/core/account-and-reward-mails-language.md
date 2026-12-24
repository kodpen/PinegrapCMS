---
name: account-and-reward-mails-language
description: The reader's language of the referral reward mail, designed welcome and reset pages, affiliate sign-up mails and "Confirm your subscription", with their amounts, dates, links
module: referral, widgets_account, form_subscription
---

## In which language does a customer read "You earned … in store credit"?
- Their own (`pg_outside_mail_lang()` by contact, account and address), whoever's request gave the reward: the friend's checkout, the panel or the job. The amounts, the balance and the last day are worded inside it, and the My Account link opens in it.
- Before, all of it came in the language of the request that completed the friend's order (#20113).

## In which language are the designed welcome and password reset pages drawn?
- `pg_outside_mail_account_lang()`: the page the person signed up or asked from, else the site's source language; staff (role below 3) keep their request's. The subject, the page's texts, its links and its direction follow it.
- The page an unknown address gets drawn and thrown away takes the same way, so the two answers of a reset stay alike in time.

## And the affiliate sign-up mails and "Confirm your subscription"?
- "Affiliate Sign Up Confirmation", the automatic "Welcome to the Affiliate Program" and `pg_fs_send_confirmation()` go through `pg_outside_mail_lang()` with the page's language first; the confirmation link opens in the language of the e-mail.
- A confirmation page that is not translated still carries the `lang` and `dir` of the language it is mailed in (`pg_tr_mail_html_lang()`).

Related: [[outside-mails-language]], [[reader-language]]
