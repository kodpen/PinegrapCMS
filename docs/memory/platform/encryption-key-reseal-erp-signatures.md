---
name: encryption-key-reseal-erp-signatures
description: Reset Encryption Key carries each ERP document signature's seal (an HMAC of the record with the key) over to the new key, area erp_signatures (#16968)
module: reseal
---

## Why do ERP signatures need their own step?
- `erp_signatures.seal` is `erp_signature_seal()` (`includes/erp/signatures.php`): an HMAC-SHA256 of the record with `ENCRYPTION_KEY`, not a value that opens. The registry's kinds only open and seal, so it has no entry.
- Before #16968 (issue #16945) a reset left every seal under the old key: `erp_signature_verify()` failed for every row and each signed quote's screen and PDF showed it unsigned, with no message.

## What does the step do?
- `pg_reseal_run()` ends with `pg_reseal_erp_signatures($old, $new)` (`includes/fn/reseal.php`), counted under the area `erp_signatures`, label "ERP document signatures", so the save's notice and warning name it.
- A record whose seal checks with the old key gets `erp_signature_seal($record, $new_key)`; one that does not check (changed after signing, or already under the new key) is skipped and stays as it is, so it still shows as not intact.
- The write is `UPDATE erp_signatures SET seal = ? WHERE id = ? AND seal = <value read>`; a write that changes no row reads the record again, three tries at most, then counts as failed. A failed read is logged and counts as one failure.
- `erp_signature_seal()` takes a last `$key = null` (null is `ENCRYPTION_KEY`). The step loads `signatures.php` itself when the ERP module is not loaded (the save is a settings request), defining the `PG_ERP_ENTRY` gate.
- The daily re-seal does not touch the seals: with the key unchanged there is nothing to move.

## How is it tested?
- `tests/reseal_test.php`: an old-key record checks with the new key after the step; a tampered one is skipped with its seal unchanged; the counts of written, skipped, failed and gone records; the run's `erp_signatures` area and its label.

Related: docs/memory/platform/encryption-key-reseal-registry.md, docs/memory/erp/erp-quotes.md
