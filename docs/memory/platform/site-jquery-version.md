---
name: site-jquery-version
description: The jQuery and jQuery UI that site pages load (get_page_content.php): jQuery 3.7.1 and jQuery UI 1.13.3 from code.jquery.com with SRI, the local copy when CDN is off, how to update them (#13082)
---

## What do site pages load?
- `get_page_content.php` prints jQuery UI's base theme, jQuery and jQuery UI in the head. With `CDN` on (the default): `code.jquery.com` jQuery 3.7.1 and jQuery UI 1.13.3, each with `integrity="sha384-…" crossorigin="anonymous"`. With `CDN` off: `assets/lib/Jquery/jquery.min.js` (3.7.0, shared with the panel) and `assets/lib/Jquery/ui/` (1.13.3).
- Until #13082 it was jQuery 3.6.0 and jQuery UI 1.13.0, with no SRI. 1.13.0 has the XSS of CVE-2022-31160 (fixed in 1.13.2), reported from the first live beta site.
- The panel loads no jQuery UI (`docs/memory/ui/panel-without-jquery-ui.md`).

## How is it updated?
- `assets/lib/Jquery/ui/` is the official download, unmodified: copy every file of the release zip over it; `jquery-ui.theme.src.css` is the zip's `jquery-ui.theme.css` (loaded with `ENVIRONMENT_SUFFIX`). The six icon PNGs were kept from 1.13.0.
- Compute each SRI with `openssl dgst -sha384 -binary FILE | openssl base64 -A` on the file fetched from the CDN, and update `tests/site_jquery_cdn_test.php`.
- The scripts still load in the head, render-blocking: inline site scripts call `$` as the page draws, so `defer` would break them.

Related: docs/memory/core/file-header-and-embedded-libraries.md
