---
name: consent-log-writers
description: Who writes consent_log rows: own e-mail and SMS marketing answers (sign-up, preferences, one-click, checkout, custom form; PR #1581, #3660), accepted checkout documents as contract rows (PR #2000)
---

## What is recorded?
- A person's own answer to a marketing question they were shown (PR #1581). Staff's and an application's: `staff-answer-consent-rows.md`; job and marketplace writers add none; a spam complaint does (`mail-bounces.md`), and so does the switch of Import Contacts and Import Users (`contact-import-opt-in.md`, `import-users-opt-in.md`) and a shop import whose file has the consent column (`platform/import-shopify.md`; SMS `platform/import-sms-consent.md`).
- Channel `email`: purpose `marketing` for `contacts.opt_in`, `group:<id>` for a list's `opt_in` row. Channel `sms`, `marketing`: the SMS box, the log being its only record (`sms-consent-box.md`).

## When is a row written?
- `pg_consent_log_answers()` (`includes/fn/privacy.php`) reads the person's rows once, writes only answers that differ from the last recorded one (`pg_consent_log_changes()`; none or `pending` counts as no answer). A second one-click POST writes nothing, a no after an unanswered confirmation mail does. The baseline is the log.
- Person: `email` after the save (the token), `user_id`, `contact_id`; activation and the preferences form add `previous_email`, the address before the save, read with them but never stored. ip, user agent: the request's.

## Which writers?
- `signup`: `pg_member_register()`, `pg_member_activate()` (`auth.php`) when `$opts['opt_in_asked']`; a ticked KVKK box adds `contract:kvkk` (commerce/checkout-kvkk-notice.md). The entrance scripts set it for a post without `pg_widget_id` (the legacy screen) as `pg_sign_up_opt_in_asked()` reads the posted `opt_in_displayed` ([[opt-in-not-asked]]), for a widget post only when `pg_member_widget_asks_opt_in()` finds a non-hidden control named `opt_in` in that widget's tree of that type.
- `email_preferences.php` form: `account` when signed in (`account_unproven`: [[email-answers-own-contacts]]), else `unsubscribe` (signed link). `marketing` as `pg_email_preferences_answer()` decides: a list ticked now is a yes, a first box not drawn no answer (`email-preferences-list-tick.md`); a list per drawn box, `refused` for all of them when the first box was cleared.
- One-click POST: `marketing` refused, `unsubscribe`, with the account using the address and its contact, else the first contact with it.
- `checkout`: `pg_consent_log_checkout()` right after the `UPDATE contacts` that writes `opt_in`, e-mail and SMS (`consent-log-checkout-writer.md`).
- `custom_form.php`, `form`: `group:<id>` granted on a single opt-in sign-up again, `marketing` granted when a member's sign-up to a mailing list switched `contacts.opt_in` on (`form-single-opt-in-resubscribe.md`); `confirm_subscription.php` the same.
- `custom_form.php`, `form`: a choice field (`pg_cf_type_has_options()`) bound to `opt_in`, not office use only, not hidden by `?show_<id>=false` in `send_to`, not named in `opt_in_not_drawn`, not a contact filled in for somebody else; answer = the stored `contacts.opt_in`. `opt_in_sms`: same call.

## Who writes contract rows?
- `pg_legal_documents_store()` (`includes/fn/legal_documents.php`, PR #2000), after the order's `order_documents` rows: one `granted` row per type both stored and accepted (`preinfo`, `contract`), source `checkout`, purpose = the type. Person from the order (`billing_email_address` as the token, `user_id`, `contact_id`); ip, user agent and `created_at` are the documents' own (`accepted_at`). Built by `pg_legal_documents_consent_events()` (`tests/legal_documents_test.php`).
- An unaccepted type writes nothing (not ticking a box is no answer), nor does a repeat call the store ignores. `kvkk` when the optional KVKK consent box was ticked (commerce/checkout-kvkk-notice.md).

The cookie notice's answers (channel `cookie`, source `banner`): `consent-log-cookie-notice.md`.

Gaps, tests: consent-log-writer-gaps.md. See consent-log-and-audit-trail.md, docs/memory/platform/sms-and-iys-rules.md
