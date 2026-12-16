---
name: certificate-chain-key-check
description: Certificate chain key check: a certificate authority on P-256 told once a certificate by the Certificate alert, and the System Status tile "Certificate Chain"
module: ops_alerts
---

## What is checked?
- Whether a certificate authority of the site's certificate chain has a key on P-256. Browsers announced they will refuse such chains (`plans/cryptography-strengthening.md`); no date is printed.
- The site's own key on P-256 never warns: a quiet detail line of the tile.

## Where is the chain read?
- `pg_ops_certificate_end()` captures the chain (`capture_peer_cert_chain`) on the connection that reads the end date, once a day, from the Certificate check `pg_ops_alerts_check_certificate()`; it runs only with https, a public host and Alerts › certificate days above 0.
- `pg_ops_certificate_chain_read()` reads each key (`pg_ops_certificate_key()`). A last certificate that is not self-signed has its root looked up in the file `pg_ca_bundle_effective()` names, by subject and key identifier (`pg_ops_certificate_issued_by()`). The server's own store (no file) or a store without it: the root is not read.
- Verdict, pure `pg_ops_certificate_chain_verdict()`: `ca_p256` (an authority read is on P-256), `root_unread` (none read is, root not read), `clear`. Kept in `ops_alerts_state.json` under `cert.chain` with `leaf_p256`, the authorities' names and the leaf's SHA-256 fingerprint. A reading without `chain` is read again.

## When is it told?
- Alert code `cert_chain_p256` (warning): once a certificate. The subject is the leaf's fingerprint and the window ten years, so a renewal whose chain still has one is told again.
- System Status tile "Certificate Chain" (short "Chain", link glyph, security group): yellow `ca_p256` with the names and what to ask the provider for, grey `root_unread`, green `clear`; none before the first reading. Not scored: the provider, not the operator, changes the chain.

## How is it tested?
- `tests/ops_certificate_chain_test.php` makes chains with OpenSSL (P-256, P-384, RSA) and a CA store file.

Related: docs/memory/platform/ops-alerts.md, docs/memory/platform/system-status-ca-bundle.md, docs/memory/plans/cryptography-strengthening-census.md
