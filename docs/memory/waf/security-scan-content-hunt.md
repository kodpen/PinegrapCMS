---
name: security-scan-content-hunt
description: Security Scan stored-content rules bug hunt (2026-12-19) - host reading, tag and attribute reading, redirects and scripts the rules missed, what read clean, what is left
module: security_scan_content
---

## What was read?
- The rule side of `includes/fn/security_scan_content.php`: the host reader, the known hosts, the rules, the sightings and the batch reader; `tests/security_content_test.php`.

## What was fixed (#16738)?
- Host reader missed `https://a@b@evil/`, a tab or line break inside the address, `%2E` in the host, `http:evil/` with no slashes, `_` in a host, IPv6 and international names: an injected script on such an address was no finding.
- A `>` inside a quoted attribute value ended the tag, and a `src=` inside another attribute's value (`title="src=/own.js"`) was read as the source: both hid a foreign script or frame.
- A meta refresh without the word `url=` (`content="0; https://evil/"`) was no redirect.
- `onload` / `onerror` handlers (`<img src=x onerror="location=…">`) were not read as code, though they run with no click.
- Backtick strings, `setAttribute('src', …)` and strings joined by `+` (`'<scr' + 'ipt'`) were not read.
- A design's asset list (`page_custom_js` / `style_custom_js` JSON) was not read: an `external-js` entry on a foreign host was no finding, and an inline entry with `a<b` was taken for markup and skipped. Plain custom JavaScript with `i<n` was skipped the same way.
- A script body over about a megabyte hit PCRE's backtrack limit and was read as empty.

## What read clean?
- `_host_known` (subdomains only, never `evil-site.com` or `site.com.evil`), `_known_hosts` (site with and without `www.`, CSP wildcard, scheme and path, quoted keywords skipped), the built-in list (Google Fonts, YouTube, YouTube no-cookie covered), the rule texts (`lang()`), `_sightings` (one host once per kind, fields joined), `_read_batch` and `_store`.

## What is left?
- A script inside an HTML comment stays a finding (`security-scan-content-reading.md`).
- `window['location'] = …`, `window.open(url, '_self')` and `\u0065`-style escapes inside a JS string address are not read.
- A CSP source of a public suffix (`*.co.uk`) makes every host under it known; it is the operator's own policy.
