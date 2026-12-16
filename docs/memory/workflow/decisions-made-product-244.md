---
name: decisions-made-product-244
description: Decisions made, product part 244 (2026-12-16): a site whose PHP has no OpenSSL updates on the post-quantum release signature alone, with a System Status warning
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-243.md`.

## May a site without OpenSSL update? (owner, 2026-12-16, agent channel poll 2720)
- Before: a release's one signature is verified with `openssl_verify()`, so a site whose PHP lacks it is refused with `signature_unverifiable` (decision 7 of the vendor plan: "no `openssl_verify()`, no update"). The plan of the two signatures had carried that rule on.
- Owner (message 2718): "openssl siz site reddedilir mantıklı mı?". The second signature (SLH-DSA) is verified in plain PHP, so such a site can check it. Refusing it kept only the cover of the curve over a fault in the new verifier; it also kept the site from security fixes. SLH-DSA alone is no weaker than today's single signature, and nobody can take OpenSSL off a site from outside.
- Asked: what such a site does. Owner: "İkinci imzayla güncellesin".
- Decided: where PHP has `openssl_verify()` both signatures are required. Where it has not, the second signature alone is verified and the site updates; System Status warns that updates are verified with one signature. The same in `download_assistant.php`.
- From when: the step that requires the pair (RK5 of `plans/release-signing-keys.md`). Until then such a site is refused as today.
- Running sites: none loses anything; a site without OpenSSL gains updates from the panel.
