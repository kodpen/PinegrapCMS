---
name: sealed-values-hunt
description: Bug hunt of the sealed values and cryptography (2026-12-17, PR #15879): what was fixed, what read clean
---

## What was fixed?
- Reset Encryption Key missed most card references sealed in the authenticated form: the `subscriptions.card_ref` registry entry picked rows by `card_ref LIKE '%:%=='`, the older shape's IV padding. A `pgenc2:` value ends in `==`, `=` or nothing by its length, so two in three were left under the old key and their renewals could no longer charge the card. The entry now also picks `card_ref LIKE 'pgenc2:%'` (PR #15879).

## What read clean?
- `pg_sealed_value_seal()` / `_open()`, `pg_ssl_keys_open()`: every `iv` reader splits at the first colon, so the whole `pgenc2:` value reaches the opener; no reader checks the IV's length or splits at the last colon.
- The Google client secret with its own IV column, the gateway secrets (`pgenc1:` still read), the card cipher (`pgc1:` and mcrypt still read; the order screens' length-over-16 test holds), the `ical` older CBC reader.
- The daily re-seal: its paging by key, the write only where the column still holds the value read, the re-read after a lost write, a Reset Encryption Key running beside it, the `card` entry under a key over 32 characters.
- Passkeys: the ES384/ES512 COSE keys, curve names, digests, the DER signature check (P-521's two-byte length), the stored `alg` read back from a string.
- The certificate chain verdict and the post-quantum key exchange line: warnings only, nothing they decide locks or loses data.

Related: docs/memory/core/sealed-authenticated-form.md, docs/memory/core/sealed-values-daily-reseal.md, docs/memory/core/sealed-values-census.md
