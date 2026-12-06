---
name: encryption-key-reseal-wrong-key
description: Reset Encryption Key's reseal and AES-CBC without a MAC: how a value under the new key, or garbage from the wrong key, is told apart and skipped (pg_reseal_is_text(), #14039)
module: reseal
---

## Why is a value checked after opening?
- `iv` and `connect` values are AES-256-CBC without a MAC: a wrong key passes the padding check about once in 256 tries. `connect` values and `json` entries must decode to an array.
- A plain `iv` value that opens with the old key to non-text (`pg_reseal_is_text()`: valid UTF-8, no control characters but tab and line breaks) and with the new key to text is already under the new key: skipped, left as it is (#14039; before, about 1 in 256 such values was re-sealed as garbage on a second run or a row written after the key change). A binary value under the old key is still re-sealed.

## How is that tested?
- `tests/reseal_test.php` seals values with the new key until some open with the old key, and expects each skipped; before the fix, `test_reseal_row_write_outcomes` failed about 1 run in 256 (its new-key value gets a fresh IV each run).

Related: docs/memory/platform/encryption-key-reseal-registry.md
