---
name: encryption-key-reseal-wrong-key
description: Reset Encryption Key's reseal and AES-CBC without a MAC: how a value under the new key, or wrong-key garbage, is told apart and skipped (#14039, #14556)
module: reseal
---

## Why is a value checked after opening?
- `iv` and `connect` values are AES-256-CBC without a MAC: a wrong key passes the padding check about once in 256 tries. `connect` values and `json` entries must decode to an array.
- `pg_reseal_value()` opens every plain `iv` value with both keys. One that opens with the new key to text (`pg_reseal_is_text()`: valid UTF-8, no control characters but tab and line breaks; a `json` entry must also decode) is already under the new key: skipped, left as it is (#14039).
- Exception: when both keys open it to text, it is an old-key value only if the old-key plain is plain ASCII (`pg_reseal_is_ascii_text()`) and the new-key plain is not. Tokens and keys are ASCII; garbage text almost never is.
- A binary value under the old key (new key gives no text) is still re-sealed.

## What did #14556 fix?
- Before, a value whose old-key opening was text was re-sealed without trying the new key. Garbage from a one-block value (15 bytes) is valid UTF-8 now and then (multi-byte pairs count), so a new-key value was re-sealed from garbage, lost, about once in tens of thousands of values on a second run or a row written after the key change.
- Left: a new-key value is still re-sealed only when its old-key garbage is all printable ASCII, about 2 in 10^9 values. Only a MAC (a stored-format change) removes it.

## How is that tested?
- `tests/reseal_test.php` uses fixed cipher/IV pairs: `token-1280` under the new key, whose old-key opening is non-ASCII text (the CI failure of #14556), must be skipped; `token-9463` under the old key, whose new-key opening is text, must be re-sealed; a fixed-IV loop of new-key values checks every one that opens with the old key is skipped. No outcome depends on a random IV.

Related: docs/memory/platform/encryption-key-reseal-registry.md
