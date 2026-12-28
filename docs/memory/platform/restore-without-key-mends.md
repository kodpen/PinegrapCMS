---
name: restore-without-key-mends
description: A backup restored without its ENCRYPTION_KEY: what the site makes again by itself (link hashes, the tickets key), what the last screen counts as lost, how a seal of before is worded
module: site_key_check, install_owed
---

## What does the site put right by itself?
- The owed step `lost_key` (`pg_site_key_lost_mend()`), after the versions are done. It takes the key from `data/config.php`, as the command line's request still runs with the one before.
- The stored hashes of the links for volunteers, jurors and waiting numbers are made with the new key (`pg_encryption_key_links_remake('', $key)`), so the next message carries a link that opens. Before, every later message carried a dead one. A booking's link is drawn from its stored hash and works either way.
- The event tickets get a new key when theirs does not open; the old one is kept (`commerce/event-tickets-key-unreadable.md`). Tickets given stay valid at the door, which looks at the hash; their page shows no code any more.
- `config_text` `site_key_lost_at` keeps the time.

## What does the last screen count?
- `pg_site_key_lost()`: application and OAuth secrets, signed-in devices and shoppers, personal calendar addresses, eBay's token, flows' web addresses; the links sent; signatures. Nobody can enter these again on a settings screen, so the line about passwords does not cover them.
- A new kind of value of which only a mark made with the key is stored is added there and to `pg_encryption_key_reset_source()`.

## How is a signature shown whose seal was made with the old key?
- `pg_site_key_seal_unknown()`: signed at or before `site_key_lost_at`, it reads "cannot be checked here", on the form, the evidence receipt and the quote. Before, each was said to be edited after it was written. It is never called intact, and one signed later is still told apart.
- The PDF of such a quote stays without the signature, and the API's `seal_valid` stays false: neither can be proved.

Tests: `tests/site_key_check_test.php`, `tests/signature_verdict_test.php`.
Related: docs/memory/platform/restore-site-key.md, docs/memory/platform/encryption-key-reset-links.md, docs/memory/commerce/event-tickets-key.md
