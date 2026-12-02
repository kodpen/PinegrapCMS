---
name: decisions-made-product-153
description: Decisions made, product part 153 (2026-12-02): an SMTP certificate that fails on one port is repaired on the same host's other secure port, stored and told; mail verifies against the chosen CA store
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-152.md`.

## What does the site do when an SMTP server's certificate does not verify? (owner, 2026-12-02, said to the architect)
- Before: "Send a test e-mail" failed with "certificate verify failed" after every new installation (the provider's 587 shows an expired certificate for another name, its 465 verifies); each time someone changed the port by hand, and the next installation met it again. Mail was verified against PHP's own store only.
- Owner, with the failed test's text: "bu ssl hatasını geliştirme başladığından beri her dev reinstall da yaşıyorum ve bir ajan düzeltiyor ve bırakıyor. ben ise otomatik düzeltecek bir mekanizma istiyorum" and "bu sefer artık sadece bu seferlik düzelmesin".
- Decided: when an SMTP connection fails on the server's certificate, the site tries the same host's other secure port with full verification, uses and stores it when it verifies, and says what it did; when nothing verifies it says what is wrong with the certificate.
- Architect (2026-12-02): verification is never switched off and no sign-in goes over an unverified connection; the pair is 587 with STARTTLS and 465 with implicit TLS; mail verifies against the store `pg_ca_bundle_effective()` gives.
- Running sites: a port that verifies is not touched; a stored port changes only after its certificate failed and the other port's verified.
- Reviewed places: `email()` (`includes/fn/mail.php`), the system, campaign and Workspace mailbox SMTP routes, `pg_mail_settings_send_test()`.
- Where it is written: `platform/smtp-certificate-repair.md`, `platform/ca-store-choice.md`.

Related: docs/memory/workflow/decisions-made-product-152.md, docs/memory/platform/smtp-certificate-repair.md, docs/memory/platform/ca-store-choice.md
