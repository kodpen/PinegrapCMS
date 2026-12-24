---
name: order-legal-documents-language
description: The language an order's legal document copies are kept in: the checkout's pg_lang in orders.legal_acceptance, held around the store by a payment message's completion (#15973)
module: order_completion
---

## Which language are the kept copies in?
- The language the visitor read and accepted them in. Architect (2026-12-17): the copy is the evidence of what was accepted, so it cannot be another text than the one read (#15973).
- The visitor's own return (`submit_order.php`) draws them in its request's language: the form posts `pg_lang`, `init.php` defines `FRONTEND_LANGUAGE`.

## How does a payment message's completion know it?
- `orders.legal_acceptance` (JSON, written at every redirect, #17085) has the key `pg_lang`: `pg_tr_language()` when `pg_tr_active()`, '' for the site's own language (`pg_order_legal_acceptance_json()`, 5th argument). No column, no schema step.
- `pg_order_legal_acceptance_read($json, $ip, $now, $served)` returns `language`: the key when `$served` (`pg_tr_served_languages()`: enabled, not the source) holds it, else ''. No key (NULL, or a row written before #15973), not a code, or a language no longer served: '' (the site's own, as before).
- `pg_order_complete_from_payment()` puts it in `$context['legal_acceptance']['language']`; `pg_order_complete()` runs `pg_legal_documents_store()` inside `pg_tr_in_language()`.

## And a store with legal documents and KVKK off? (#17085)
- The redirect still writes the JSON, with `types` [] and `"shown": false` (`pg_order_legal_acceptance_json()`, 6th argument `pg_legal_documents_enabled() || pg_legal_kvkk_enabled()`), so the payment message's receipt is in the checkout's language there too. Symptom fixed: a PayTR order (or Stripe/PayPal without the visitor's return) from `/en/` mailed its receipt in the site's own language.
- Read back, `shown` is false: no type, no copy (`pg_order_complete_keeps_legal_documents()`), even when the store switched the documents on since; the language still holds the receipt.
- Its readers are `order_completion.php` and `pg_order_mail_lang()`; the order screen, API, Workspace, ERP and exports read `order_documents`, so no screen shows an acceptance for it.
- An order that never went to a payment service gets the JSON at completion ([[customer-other-language-after-order-hunt]]).

## How is the language switched and given back?
- `FRONTEND_LANGUAGE` is a constant and cannot be taken back, so `includes/fn/translate.php` holds one: `pg_tr_in_language($code, $build)` checks the code with `pg_tr_request_language()` (the rule `pg_tr_define_from_request()` applies to a posted `pg_lang`, pure part `pg_tr_served_code()`), then `pg_tr_hold_language()` sets `pg_tr_held_language()` and restores the earlier value in `finally`.
- `pg_tr_language()`, `pg_tr_active()` and `lang()` (through `pg_lang_frontend_language()`) read the held language first; `pg_tr_suspend()` still wins for staff text.
- The receipt of this path is drawn in the same held language (`pg_order_complete_customer_language()`, `order-completion-hunt.md`).

## What is not done?
- Copies kept before #15973 are not redrawn.
- A stored (edited) template is one text for every language; only the built-in templates and `lang()` labels change with the language.
- Tests: `tests/legal_documents_language_test.php` (read with and without the key, a language no longer served, the hold, source assertions for the context).

Related: commerce/order-completion-from-payment.md, commerce/order-legal-documents.md, core/site-fetch-language.md
