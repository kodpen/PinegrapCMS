---
name: qr-code-picture
description: A QR code read in a picture already on the page (PgQrScan.picture): an image element, a canvas or a file in, text and corners out; large photos, a picture of another site, a broken picture
module: qr
---

## How does a screen read the QR code in a picture it already shows?
- `PgQrScan.picture(source, why)` in `assets/js/pg_qr_scan.js`, printed with `pg_qr_scan_script()`; the contract is at the top of the file. It answers a promise: what `PgQrRead.read()` gives, or `null`. It never fails: `why(reason)` is told why there is no answer.
- No screen offers it yet: where it is offered is the owner's to say.

Related: docs/memory/core/qr-code-scanner.md, docs/memory/core/qr-code-generator.md
