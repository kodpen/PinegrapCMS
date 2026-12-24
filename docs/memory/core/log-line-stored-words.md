---
name: log-line-stored-words
description: A Site Log line of a payment or an e-mail names the payment method and the bounce kind as the panel does, not by the stored value (Offline Payment, hard); the helpers that word them
module: payment_provider, mail_bounces
---

## Why did a Turkish or German log line hold an English word?
- The sentence was translated and its value was not: the stored payment method ("Offline Payment", "Credit/Debit Card") and the stored bounce kind ("hard", "complaint", "manual") went into `{var:N}` as they are (#20084).

## Which helper words them now?
- `pg_payment_provider_log_method()`: `pg_payment_method_label()` in the panel's language, and the provider's name in brackets for a card.
- `pg_mail_bounce_stopped_line()`: the whole line of an address that gets no more e-mail, the kind by `pg_mail_bounce_kind_label()`, the label the panel shows.
- Both run in `pg_staff_lang()`: a customer's own cancellation is a request in the customer's language.

## What is no fault?
- A service's name (PayTR, Stripe), and the message a payment service or mail server answered, kept in its own words.
- Older lines keep the words they were written with.

Tests: `tests/site_log_payment_mail_words_test.php`.
