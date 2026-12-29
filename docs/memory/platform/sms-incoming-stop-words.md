---
name: sms-incoming-stop-words
description: A stop word received by SMS (or WhatsApp): the words, the sms/marketing refusal per contact of the number, written once per answer and never over a newer one
module: sms_inbox
---

## What does a stop word do?
- The whole message alone (STOP, STOPALL, UNSUBSCRIBE, CANCEL, END, QUIT, IPTAL, RET, DUR, ARRET, BAJA, STOPP; any case, letters' marks ignored): `pg_sms_stop_refusal()` writes an `sms`/`marketing`/`refused` consent row with source `message` for each contact of the number; the İYS push sends it on. A number no contact has records nothing (the log needs a person).
- Ignored around and inside the word: spaces, punctuation ("Stop,", quotes, brackets), invisible format characters (BOM, zero-width space), combining marks (the dot of a lowercased "İ"); bug hunt 2026-12-17. "stop sending" is no stop.
- A message the provider itself took as an opt-out is a stop whatever its words: İleti Merkezi's `action` UNSUBSCRIBE, Twilio's `OptOutType` STOP (Advanced Opt-Out, a keyword the account set; 2026-12-17).
- The conversation still opens. The refusal is written after the ingest and not for a duplicate, so a message the provider sends again is refused once.
- No row for a contact already refused or who answered after the message's `at` (`pg_sms_stop_due()`): a polled stop the channel did not keep (held, archived) is read on every ask for two days and wrote a refusal each time (fixed 2026-12-01).

## Which languages' words count?
- Owner (2026-12-29): ARRET, BAJA and STOPP count on every site, whatever its language. Before (#23421) a French or Spanish customer's answer was read as a question and the next campaign reached them.
- Marks are taken off with `pg_transliterate_to_ascii()`: "ARRÊT" is ARRET. A sentence holding a word ("arrêt de bus ?", "baja el precio") is no stop. `pg_sms_stop_words()` is the only list; no screen or API text names the words.

## Which word brings a customer back?
- None: START is read as a question. Twilio's `OptOutType` START is not read either; the consent comes back by the customer's own later yes (a form, the checkout, the account).

## Where is it tested?
- `tests/sms_inbox_test.php` (`test_sms_inbox_stop_words`, `test_sms_inbox_stop_words_as_sent`, `test_sms_inbox_stop_words_languages`, `test_sms_inbox_twilio_opt_out`, `test_sms_inbox_stop_written_once`).

Related: docs/memory/platform/sms-incoming.md, docs/memory/workspace/mail-phone-decisions.md
