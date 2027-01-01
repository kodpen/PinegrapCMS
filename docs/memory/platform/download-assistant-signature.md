---
name: download-assistant-signature
description: Root download_assistant.php checks manifest.json and its .sig before the package (#12682): unsigned only when both are 404, half an answer fails, OpenSSL required, size and SHA-256 of the entry
---

## What does the assistant fetch before the package?
- `https://kodpen.com/manifest.json` (64 KB cap) and `https://kodpen.com/manifest.json.sig` (4 KB cap) through `da_fetch_small()`: https only, redirects included, the package's certificate rules.
- Only a 200 body is read and capped: kodpen.com answers a missing file with a whole HTML 404 page, larger than 4 KB, so a capped 404 read every unsigned site as failed. (Without the assistant's User-Agent kodpen.com answers 403, which fails.)
- `da_signature_verdict()` decides; it is asked on the page (fresh and update states) for the quiet line, on the POST before the download, and again when the whole package has arrived in parts; those two decide.

## When is a package unsigned, and when does it fail?
- Unsigned only when both answer 404: installed as before; the page says before the button "This package carries no signature: it is trusted by the certificate of kodpen.com alone."
- Half an answer (one 200, one 404), another status, no answer or a body past its cap: failed (`answer` or `half`), never unsigned, so dropping one file cannot switch the check off.
- Both 200: OpenSSL missing refuses (`openssl`, no fallback); the signature must give `openssl_verify(..., OPENSSL_ALGO_SHA256) === 1` with one of the keys (blanks stripped, strict base64; `signature`); the manifest must read as `pg_vendor_manifest_read()` reads it, its language packs passed over (`update-manifest-read.md`), plus one entry of the kind (`full` for an install, `update` for an update; `manifest`); on an update its version must not be older than `VERSION` (`older`).
- After the download, before the ZIP is opened: size, then SHA-256 against the entry (`da_package_verdict()`); a mismatch deletes the package. Every reason has its own message (`da_signature_message()`).

## What does the file carry of the software?
- `da_release_keys()`: `kp-2027a` and `kp-2027b` (P-384), a byte copy of `pg_vendor_release_keys()` (`vendor-api-release-keys.md`); a key change is made in both places in one PR, or the test fails.
- `da_manifest_read()` and `da_signature_verify()` copy the software's readers; the api2 check and its fixed key are untouched (`workflow/decisions-made-product-5.md`).
- Publishing `manifest.json` and `.sig` beside the two ZIPs at kodpen.com is the vendor's work; until then every site sees the unsigned case.

## Tests?
- `tests/download_assistant_signature_test.php`: keys equal to the software's, manifest shapes, every verdict with a throwaway P-256 pair made at test time (wrong signature, other key, wrong size and hash, half answers, none published), the order around the download and the line before the button.

Related: docs/memory/platform/download-assistant-download-and-unpack.md, docs/memory/platform/vendor-api-update-download.md
