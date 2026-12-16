---
name: vendor-api-release-keys-pq
description: The vendor's new release key pairs kp-2027a and kp-2027b (ECDSA P-384 + SLH-DSA-SHA2-192s), public halves and fingerprints, for plan release-signing-keys steps RK2 and RK5
---

## What are they?
- Owner (2026-12-16): two key ids, each a pair, made on the vendor's side for plan `release-signing-keys` (two signatures, both required). `kp-2027a` signs releases; `kp-2027b` is the spare.
- Both halves are in `pg_vendor_release_keys()` and `da_release_keys()`, an id naming its pair (`ecdsa`, `slh_dsa`); `kp-2026a` / `kp-2026b` are gone (`vendor-api-release-keys.md`, `vendor-api-update-two-signatures.md`).
- The vendor's API verifies the same two-line signature file before it offers a release; its answer's `sig_key_id` is `kp-2027a` after the switch.

## What are the fingerprints?
- SHA-256 of each PEM's text with its final newline (the form of `vendor-api-release-keys.md`):
- `kp-2027a` P-384 `dffc44a967727096e1fbf69acf32dd46097fe5fb5f01c1c51878ee2bda3010ba`
- `kp-2027a` SLH-DSA `fbd4055f4a1fbb5923bd12ee26835d9a3f4f706d4e67344e099e9f3199eca66d`
- `kp-2027b` P-384 `0bea36326a4b2e6ae6e7824b93dd5067876506fdebdb5ac2cd61b449c7851613`
- `kp-2027b` SLH-DSA `d313807d7140f18482879f800b796a6f71261286f549b992389da4e7826754bd`

## What are the PEMs?
- As OpenSSL writes them (64-character lines, final newline). The SLH-DSA key is a SubjectPublicKeyInfo with OID 2.16.840.1.101.3.4.3.22; its last 48 bytes are the raw public key RK4's verifier takes.

`kp-2027a` P-384:
```
-----BEGIN PUBLIC KEY-----
MHYwEAYHKoZIzj0CAQYFK4EEACIDYgAEyAol1H1MYvJoT9F0vVmPQgig+h1DWsoa
lUD09SHvyDq71E/Kt7TRZ4DzhdUCcOUBp7pYyc167qTZbC3LuAtFwOd2ae5MgEvZ
VMzxs5RgvFgRZjX0jXaE9bp/8xJMxMAB
-----END PUBLIC KEY-----
```
`kp-2027a` SLH-DSA-SHA2-192s:
```
-----BEGIN PUBLIC KEY-----
MEAwCwYJYIZIAWUDBAMWAzEAKFYj2xHMzB03R9ZyF8wi6bGRSm9AdZAN0uUQLLwh
ruo4m6Dw3tIm1zm1IhE42dPq
-----END PUBLIC KEY-----
```
`kp-2027b` P-384:
```
-----BEGIN PUBLIC KEY-----
MHYwEAYHKoZIzj0CAQYFK4EEACIDYgAEOCLnKlb+ZKS+9dd+XK38tbK1dGvRK25M
Xj5zp6vHrYUJTaWpfydozEog3W+kab+QwzZ17JL+0h2jcpKLIz0JWHo/9XnkSU1A
9cFOngMbIaf1nEUB69xkJV5ZR3K46icq
-----END PUBLIC KEY-----
```
`kp-2027b` SLH-DSA-SHA2-192s:
```
-----BEGIN PUBLIC KEY-----
MEAwCwYJYIZIAWUDBAMWAzEAfA6YlNyVv5RkzvRfTkWXYPAORNo3e7G8fzk+oGTy
uccnba8ePX/8gx8OiHIXdRzD
-----END PUBLIC KEY-----
```

## How was the signature form checked?
- The vendor's signer and verifier passed NIST's ACVP vectors for SLH-DSA-SHA2-192s (keyGen, sigGen, sigVer, pure form) and verify OpenSSL 4.1's signatures and back (`openssl pkeyutl -rawin`, empty context).
- A signature by these keys is checked with OpenSSL and with RK4's verifier before the first release signed with them.

Related: docs/memory/plans/release-signing-keys.md, docs/memory/platform/vendor-api-release-keys.md
