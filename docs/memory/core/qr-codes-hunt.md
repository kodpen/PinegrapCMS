---
name: qr-codes-hunt
description: Bug hunt of the QR codes (includes/fn/qr.php and its callers): the three faults fixed, what read clean, what was left
module: qr
---

## What was fixed?
- Queue QR poster (`queue_poster.php`): `pg_waiting_place_url()` built the printed address on `HOSTNAME`, the request's Host header; a poster printed from the panel opened on another host carried that host. Now `HOSTNAME_SETTING`.
- Volunteer place poster (`edit_volunteer_programme.php?view=poster`): an address past `pg_qr_max_length()` (a place name of three- or four-byte letters, such as Chinese or emoji; two-byte Turkish letters stay under it) gave `<img src="">`. `pg_volunteer_poster_qr_html()` now writes the address out instead.
- Edit Short Link: a non-pattern name whose percent-encoded address passes 1,000 bytes made the "QR Code" card vanish. The card now stays with "This address is too long for a QR code. Use a shorter name to get one." and the address.
- Tests: `tests/qr_codes_hunt_test.php`.

## What read clean?
- `qr.php`: byte mode always, version from the RS block table, count field 8 bits below version 10 and 16 from there, label/id/class escaped with `h()`, the error handler restored.
- Secret QRs inline SVG only: two-step setup (`mfa.php`, `pg_mfa_account_section()`, the account security widget), device pairing, File Manager one-time link, Workspace guest and share links, accountant pack link, phone preview link. Each shows the key or link as text too.
- Hosts: short links, booking/meeting link, certificates, prototype links, Workspace guest links and the volunteer poster use `HOSTNAME_SETTING`.
- Access: queue poster and Edit Short Link need manager; the volunteer poster checks `pg_volunteer_user_sees()`; the accountant screen `validate_erp_access()`.

## What was left?
- `pg_volunteer_poster_url()` and `pg_volunteer_certificate_url()` put `OUTPUT_PATH . OUTPUT_SOFTWARE_DIRECTORY` (HTML-escaped) into a raw URL; harmless for an ordinary path.
- `pg_waiting_screen_url()` (kiosk and screen links) still uses `HOSTNAME`; it is no QR and was left to a queue hunt.
