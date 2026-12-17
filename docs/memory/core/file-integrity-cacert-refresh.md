---
name: file-integrity-cacert-refresh
description: Before a release both cacert.pem copies (data/ and includes/iyzipay-php/) are replaced with the current Mozilla bundle, byte for byte identical.
---

## Must cacert.pem be refreshed before a release?
- Yes. `pinegrap/data/cacert.pem` (the copy the operator points to with `CURL_CA_BUNDLE`) and `includes/iyzipay-php/cacert.pem` (used by the iyzipay client itself via `CURLOPT_CAINFO`) are the Mozilla root bundle: replace both with the current `https://curl.se/ca/cacert.pem`, byte for byte identical.
- `data/` is outside the scope; the iyzipay copy is inside `includes/`, so it changes only with a release (tag), and after replacing it on the dev machine the dev reference is generated again.

Related: `file-integrity-github-reference.md`
