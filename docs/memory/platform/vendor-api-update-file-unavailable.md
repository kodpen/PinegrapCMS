---
name: vendor-api-update-file-unavailable
description: Update download: a manifest, signature or package the server did not give (not 200, empty) is told as not downloaded with its HTTP status, apart from signature_invalid and download_refused (#13076)
module: update, update_download
---

## What happens when the manifest or signature is not downloaded?
- `pg_vendor_update_download()` passes `manifest_fetch` and `signature_fetch` (http_status, bytes) to `pg_vendor_update_steps()`. At the signature step, a status other than 200 or an empty body refuses as `manifest_unavailable` or `signature_unavailable` before the verify result is read. Nothing is installed.
- Text: "The update files could not be downloaded from the update server (HTTP {var:1}). Nothing was installed."; an empty 200 body: "The update server sent empty update files, so they could not be downloaded. Nothing was installed." The log line carries the status; it is not a security event.
- An error page larger than the cap (64 KB manifest, 32 KB signature) ends the transfer at the cap; `pg_curl_run()` keeps its status as `capped_status` and `pg_vendor_update_file_answer()` reads it as that status with no body, so a 500 HTML page is `…_unavailable` (HTTP 500). Before, it was cURL error 23 and "Error while get files…".
- A cURL failure (timeout, a 200 body past the cap) still answers status 0 and is `download_failed` with "Error while get files…".

## And a package the server did not give?
- The steps keep a package answered 404 or 500 `download_refused` (the vendor's vector `package_http_404`). `pg_vendor_update_download()` then asks `pg_vendor_update_package_not_given()` (the API's host, no redirect, status not 200) and refuses it as `package_unavailable`: the same "could not be downloaded (HTTP …)" text, no security event. Before, it said the package "was not served from the update server's own address" and logged a security event.
- In a part's answer 429 and 500 to 504 are tried three times first (`update-download-in-parts.md`).

## When is it still `signature_invalid`?
- Both files arrived and a required signature does not verify: openssl_verify answered 0, -1, false or null (no strict base64, not two lines), or the SLH-DSA line did not verify (`vendor-api-update-two-signatures.md`). A security event, today's text.

## Why?
- On the first signed beta (2026.11.0) the vendor server answered HTTP 500 for both files; the screen said "The signature of the update could not be verified" and the hunt went to the keys instead of the server (#13076).

## Tests?
- `tests/vendor_update_steps_test.php` `test_vendor_update_steps_unavailable_files` and `test_vendor_update_unavailable_files_texts`, `test_vendor_update_file_answer_capped_error_page`, `test_vendor_update_package_not_given`. Not in `tests/fixtures/vendor_api/update_steps.json`: it is the vendor's copy, kept byte for byte (sha256 in `vendor_api_test.php`); its `signature_missing_file` case (no fetch facts, verify null) still passes as `signature_invalid`.
