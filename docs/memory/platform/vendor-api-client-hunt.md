---
name: vendor-api-client-hunt
description: Bug hunt of the Kodpen API client on the site's side (vendor_api.php, license_check(), the release check): what was fixed, what read clean, what was left
---

## What was fixed?
- Check License forced a licence request on every reload: the address kept `check_license_again=1`, and a screen link that copies the query carried it on. The value is now the moment the button was drawn; `pg_license_force_requested()` forces only when no check came after it (`license-check.md`).

## What read clean?
- `pg_vendor_api_base_from()`: only https, host, port, path ending in `/v1`; anything else calls nothing.
- Every call: no redirect (`follow` 0, so the bearer key never reaches another host), connect 4 s, total 8 s, 64 KB cap; a capped or cut body is a cURL error, never an answer.
- `pg_vendor_api_problem()` reads status and `code` only; `title` and `detail` are never shown. The card's diagnostic escapes cURL's text and the first 300 bytes of a body.
- `pg_license_map_v1()`: an error, timeout, HTML page or non-schema 200 is status '' (15-minute retry), never a valid licence; the type is escaped on the card.
- `pg_vendor_release_read()` / `pg_vendor_release_offer()`: an unusable answer offers nothing, ends the beta site's second ask, and takes the error path; no PHP warning on an empty, non-JSON or wrongly typed body.
- Canonical site name against all of `site_host.json`; nothing logs the key; no PHP 7.1 incompatibility in the three files.

## What was left?
- A Hostname stored with a scheme or path before `pg_general_hostname_posted()` (`ui/screen-settings-general-email-hunt.md`) goes out as it is; the server refuses it (422) and the card reads the technical failure every 15 minutes. The key field already warns ("none"); cutting it client-side would change which name a licence binds to.
- With `PG_VENDOR_API_URL` malformed no request is made, yet the update check says "received an invalid response" (`pg_update_server_error()`); only a test server meets it.
