---
name: signature-record-outside-text
description: A sealed signature record cleans its outside text (browser string, authority) before the seal; stamp nonce is minimal DER; stamp time read only from a real GeneralizedTime
module: signature
---

## Why is the browser string cleaned before it is sealed?
- `pg_signature_store()` seals the record in PHP, then writes it; the site runs with `sql_mode` empty, so a utf8mb4 column silently drops a byte that is not UTF-8 and everything after it. The stored text then differs from the sealed one and the receipt says "The stored record does not match its seal" for a genuine signature.
- Before PR #PRNUM the browser string was cut with `substr(…, 0, 255)`: a cut in the middle of a character, or a header that is not UTF-8, broke the seal. Now `pg_signature_record_text($text, 255)` replaces bytes that are not UTF-8 and cuts on a character; the time stamp authority's address goes through it too.
- A new text column sealed from outside input goes through the same helper.

## How is the time stamp request's nonce encoded?
- As a minimal DER integer: `pg_signature_der_unsigned_bytes()` drops leading zero bytes, `pg_signature_der_integer_bytes()` adds one only before a high bit. Before PR #PRNUM a random nonce starting with a zero byte (about 1 in 512 requests) was sent padded, which a strict decoder such as OpenSSL refuses; the signature was then stored without a stamp.

## Where is the stamp's time read?
- `pg_signature_der_find_time()` takes the first 0x18 node whose content is shaped like a GeneralizedTime (`YYYYMMDDHHMMSS[.f]Z`). The message imprint before genTime holds random digest bytes that can read as a 0x18 node; before PR #PRNUM that garbage was taken and the receipt showed the stamp with no time.
- Tests: `tests/signature_record_text_test.php`.

Related: docs/memory/designer/signature-field-evidence.md, docs/memory/designer/signature-timestamp-rfc3161.md
