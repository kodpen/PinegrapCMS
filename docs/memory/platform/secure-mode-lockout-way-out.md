---
name: secure-mode-lockout-way-out
description: The loop guard's 500 page of a site locked out by Secure Mode behind an untrusted proxy points at test_secure_mode.php as the way out and never names a file constant
---

## What does a locked-out site show?
- Secure Mode on, and a proxy not listed under Trusted Proxies says https: every panel page answers the loop guard's 500 (`init.php`, `get_file.php`). Its text said "List the proxy there, or turn off Secure Mode", which nobody can do while every panel page answers 500.

## What is the way out it names?
- Architect (2026-12-19, agent channel message 3848): the 500 text gets one sentence that links `test_secure_mode.php`: the page that names the proxy to list and how to get back in. The sentence about listing the proxy or turning Secure Mode off stays, worded as what to do once the panel is reached.
- The 500 page names no constant, no file and no `config.php`. The release note with the file-only last resort stays on the test page alone.
- One text for both places (`init.php`, `get_file.php`), not two copies.

## Why does that keep the owner's rule?
- Owner: an operator never edits `data/config.php` to make HTTPS work, and the file-only last resorts stay (`workflow/decisions-made-product-19.md`). `test_secure_mode.php` is public for this very state: it has to answer while Secure Mode locks the site out (`workflow/decisions-made-access.md`). Pointing at it is not naming a constant on a screen.

## Where does it stand?
- Not in the code on 2026-12-19; given out as one fix. Its PR removes this section.

Related: docs/memory/platform/secure-mode-proxy-offer.md, docs/memory/platform/proxy-https-trust.md, docs/memory/waf/waf-secure-mode-enable-guard.md
