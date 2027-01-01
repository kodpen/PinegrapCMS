---
name: sms-codes
description: One-time codes by SMS (includes/fn/sms_codes.php): session hash bound to purpose, subject and number, ten minutes, five guesses, queue reference and expires_at per send
module: sms_codes
---

## What is built?
- `includes/fn/sms_codes.php`: the shared code (`tests/sms_codes_test.php`), the cash-on-delivery code (#2669, decided in #2670) and the member sign-in code (decided in #2672).
- Purposes `cod` and `signin` (`pg_sms_code_purposes()`); six digits (`pg_sms_code_new()`), ten minutes (`pg_sms_code_lifetime()`).

## Which orders need the COD code?
- `pg_sms_cod_applies()`: a cash-on-delivery order (`pg_order_is_cod()`, the one rule in `commerce/cash-on-delivery.md`) while `pg_sms_code_on('cod')`: the SMS Messages card's `cod_code` event (kind `otp`, fields `store`, `code`, off by default) and `pg_sms_ready()`. Only the code needs the provider; the COD rule never asks it (#16918); marketplace and ShipWorks orders skip checkout.
- Unpaid COD order: "Payment on delivery", out of the cancel sweep (`commerce/cash-on-delivery-unpaid-state.md`).
- `submit_order()` checks it after the pre-save hook and the offer-use check (`pg_order_offer_use_check()`), only when nothing else stops the order, against the order's stored `billing_phone_number`: not a mobile marks `billing_phone_number`, the rest `sms_code`.
- A right code used by a submit the stock hold refuses is put back (`$sms_code_kept`).

## Where does the customer ask for it?
- `pg_sms_cod_field_html()`: code field and "Send the code", shown while `Offline Payment` is chosen (radio or the hidden single method). Classic order preview and express order: in the payment methods; custom layouts and the designer order preview through `$system`; the designer express order after both payment sections (a second copy goes).
- The button posts `sms_code.php` (`purpose=cod`, token, the form's `billing_phone_number` if any, else the order's): JSON `ok, error, message`; token 403 (`pg_sms_code_token_ok()`), only the session's `incomplete` order, `off` 409, `number` 400, `limit` 429, `send` 503.
- Firewall buckets (`pg_sms_code_limits()`): 3 per subject in 10 min, 5 per number, 10 per address an hour; a refused send counts.

## Who gets a sign-in code?
- `pg_sms_signin_offered()`: role 3 with a factor (`pg_mfa_has_factor()`), a mobile number on the linked contact (`user.user_contact` → `contacts.mobile_phone`), event `signin_code` on. Staff (0-2) never; the code is no factor of its own (`pg_mfa_has_factor()`, `/auth/login`, ShipWorks, account page proofs, recovery unchanged). `mfa.php` verify: `sms_send` (PRG, notice in the session) and `sms_verify`, which shares `pg_mfa_attempt_blocked()` and passes as the app code does.
- The code field shows while `pg_sms_signin_sent($user_id, $number)`: a live code sent to the contact's current number.

## How is a code kept and checked?
- `pg_sms_code_keep(&$store, $purpose, $subject, $number, $code, $now)`: SHA-256 of purpose, subject (`order:12`), E.164 number and code; one per purpose, a newer replaces the older. Refuses an unknown purpose, an empty subject or number.
- `pg_sms_code_check()`: `''` accepted (used up), `code_wrong`, `code_expired` (none, too old, kept in the future, fifth wrong guess, another purpose, subject or number). A check for something else leaves the code as it is, so a changed billing phone needs a new code.
- Kept in `$_SESSION['software']['sms_code'][<purpose>]` by `pg_sms_code_send()`.

## How does it reach the queue?
- `pg_sms_code_queue_options($purpose, $subject, $now, $nonce)`: a reference per send (`code:<purpose>:<subject>:<time>:<nonce>`, the queue's characters only, at most 64), since the queue dedupes a reference; `expires_at` at the code's end, so a late one is dropped (decided in #2432: the normal SMS route, kind `otp`).
- The number goes in as `pg_sms_dial($number)`.
- It is sent as the request ends; the job is the fallback: `sms-code-sent-at-once.md`.

Related: docs/memory/platform/sms-outbox-queue.md, docs/memory/platform/sms-order-messages.md, docs/memory/platform/sms-and-iys-rules.md
