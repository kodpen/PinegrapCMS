---
name: translation-record-earlier-wordings
description: What the translation store keeps of a form record's answer that is edited several times or emptied: the present wording and the one before it; which function drops the rest, and what it costs
---

## Which wordings of an edited answer stay in the store?
- Architect (2026-12-30): when a record's use moves on to a new wording, the old one that no use names any more, neither as its text (`string_id`) nor as its earlier text (`prev_string_id`), goes with its translations. When an answer is emptied, none of its wordings stays.
- The one wording before the present one stays: it shows what changed, and the record's delete and the privacy erase find it ([[translation-record-texts]]). Before, an answer edited twice left its first wording behind, named by nobody.
- Only owner type `form_records`. What a page, a calendar event or another owner leaves behind stays on purpose.
- Owner (2026-12-30): what had piled up before this is left as it is ("Olduğu gibi kalsın"): no clean-up step, no sweeping job.

## Which function does it?
- `pg_tr_records_reworded()` in `includes/translate/record_texts.php`, called by `pg_tr_store_owner_segments()` with the uses that changed, which `pg_tr_uses_rewrite()` returns as they were. It drops through `pg_tr_texts_drop()`: only strings of kind `content` that nothing uses.
- It runs after `pg_tr_addresses_hand_over()`, which still reads the old wording's translation when only an address in the text moved.

## What about a record set back to Incomplete?
- It has no uses, but its answers are there: their present texts stay for when it is completed again, and its delete finds them by the answers. The wordings before them go.

## What does it cost?
- `prev_string_id` has no index: who names a wording as its earlier one is asked once a pass, and only when a wording has no use left. It reads every use: 3 ms of 30,000 (MariaDB 10.11, sandbox 2026-12-30).
- On a form with 10,000 records and those uses: an edited record 16 queries instead of 10, about 5 ms more; a pass in which 10,000 answers changed a second time 4.1 s instead of 3.0 s, most of it the delete of 10,000 texts; a pass in which nothing changed asks nothing.

## How is it tested?
- `tests/translation_record_texts_test.php`, the `reworded_*` roads.
