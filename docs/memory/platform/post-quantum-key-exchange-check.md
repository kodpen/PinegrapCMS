---
name: post-quantum-key-exchange-check
description: System Status tile "Post-Quantum Key Exchange": whether the site's own HTTPS takes the hybrid X25519MLKEM768 group, measured once a day beside the certificate
module: ops_alerts
---

## What is measured?
- Whether the site's own HTTPS completes a TLS handshake when the client offers the hybrid group X25519MLKEM768 and nothing else. The web server or the service in front of it chooses the key exchange; the software only measures and says so (`plans/cryptography-strengthening-own-side.md`).

## Where and when is it read?
- `pg_ops_pq_key_exchange_read()`, called from `pg_ops_certificate_end()` once a day by the Certificate check `pg_ops_alerts_check_certificate()` (https, a public host, Alerts › certificate days above 0). Kept in `ops_alerts_state.json` under `cert.pq` as `outcome` and `tls` (curl's TLS library, e.g. `OpenSSL/3.5.9`). A reading without `pq` is read again.
- curl with `CURLOPT_SSL_EC_CURVES` = `X25519MLKEM768`, `CURLOPT_CONNECT_ONLY` (no request sent), pinned to the address `api_http_check_url()` checked, no proxy, peer not verified.

## How is curl's answer read?
- Pure `pg_ops_pq_key_exchange_outcome()`: errno 0 `offered`; 35 (CURLE_SSL_CONNECT_ERROR, handshake failure) `refused`; anything else `untested`: 59 (CURLE_SSL_CIPHER) is OpenSSL before 3.5 not knowing the group, 6/7/28 the site not reached. No `CURLOPT_SSL_EC_CURVES` (PHP before 8.2) or no curl: `untested`.
- Tried 2026-12-16 with PHP 8.5 on OpenSSL 3.5.9 against `openssl s_server`: with the group, errno 0; with X25519 only, errno 35; PHP's curl on OpenSSL 3.0.13 gives 59.

## What does the tile say?
- Pure `pg_ops_pq_key_exchange_line()`. Title "Post-Quantum Key Exchange", short "Key exchange", glyph `bi-arrow-left-right`, security group, after "Certificate Chain". Not scored; no alert.
- `offered`: green, "This site's HTTPS offers post-quantum key exchange."
- `refused`: grey note, never a warning, chip "Not offered": "… does not offer post-quantum key exchange yet. It is set on the web server or the service in front of it: ask your host."
- `untested`: grey, chip "Not tested", "Cannot be tested from this server (OpenSSL/x.y.z)."
- No tile before the first reading.

## How is it tested?
- `tests/ops_pq_key_exchange_test.php`: the outcome from curl's errno and the line for each outcome.

Related: docs/memory/platform/certificate-chain-key-check.md, docs/memory/platform/ops-alerts.md
