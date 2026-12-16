---
name: decisions-made-product-243
description: Decisions made, product part 243 (2026-12-16): the software is made ready for post-quantum; a release is verified with P-384 and SLH-DSA together; beta sites move by hand
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-242.md`.

## Is the software made ready for post-quantum cryptography? (owner, 2026-12-16, agent channel message 2707)
- Before: two draft plans, not to be started, held what the December 2026 advisories ask of the software. A release is verified with one ECDSA P-256 signature (decision 7 of the vendor plan, `platform/vendor-api-decisions.md`).
- Owner: "planlara şifrelemeler ile ilgili planlar yazıldı değerlendirip ufaktan gerçek plana dondurebiliriz. Bilmen gereken beta siteleri elle güncelleyebilirim. API tarafı ayarlanacak mevcut planda değişiklik olursa bilgi verilmesi kâfi. Yazılım tarafını kuantum sonrasına hazirlayalim".
- Decided: the drafts are plans, `plans/release-signing-keys.md` and `plans/cryptography-strengthening.md`, taken step by step and not as urgent work.
- Decided: a release is verified with two signatures, ECDSA P-384 with SHA-384 and SLH-DSA-SHA2-192s, and both must verify; this takes the place of "ECDSA P-256 signed packages" once the plan's steps have landed. The parameter set is the architect's choice.
- Decided: no bridging build. The P-256 keys leave the code at once; the owner moves the beta sites by hand.
- The API's side (keys, signing, what the release answer names) is the owner's; a change to the vendor plan is told to him, not asked.
- Running sites: no stable release holds a release key yet, so none is cut off; a beta site updates once with `download_assistant.php`.
