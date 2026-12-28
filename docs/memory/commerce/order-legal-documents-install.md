---
name: order-legal-documents-install
description: Which new sites start with the checkout legal documents on: those in Türkiye, on every install path; no country named, the language's home country; backup and upgrade off
module: install_owed
---

## Which new site starts with the legal documents on?
- One whose country is Türkiye, in any language (#22504). The owed step `legal_documents` (`includes/fn/install_owed.php`) sets `config.ecommerce_legal_documents = 1` after the upgrades when `pg_legal_documents_on_for_new_site()` says so (PR #798); the template columns stay NULL and read the built-ins.
- Every other country (a site in Turkish for Germany too), a restored backup and an upgrade start off.

## Which country does the step ask with?
- The one named at the installation: the first step's Country, or `PG_INSTALL_COUNTRY`. The classic sample site keeps its own currency and taxes, but its legal documents follow the country named too.
- None named, or one not in the list: the home country of the language chosen, from `pg_install_region_country()`, the function the region uses. So `PG_INSTALL_LANGUAGE=tr` and the old name `PG_INSTALL_STARTER=turkish_default` alone start on.
- `install/index.php` keeps it as `owed.country` (`pg_install_owed_country()`; '' for a backup); the step reads `pg_install_owed_legal_country()`. A state kept without the field, by an older package, reads the home country of its language.
- The KVKK notice has its own switch, which this step does not write (`kvkk-notice-switch.md`).

## What was wrong before?
- The documents followed the language alone: a shop in Turkish for Germany made its buyers accept documents that name Turkish law, one in English for Türkiye sold without them (#22504).
- A Turkish classic sample site, on the screen or with `PG_INSTALL_STARTER=turkish_default`, stayed off: the owed language was the folder's `en` (#14993, fixed by PR #15064).

## Why?
- Architect (2026-12-28, agent channel message 11608): they follow the country, on every new-site path. The rule of 2026-12-11, the language, was taken when the installer asked for no country; its reason was the law the seller is under, and the country is the truer sign of that. They are a setting the Turkish distance selling rules ask of the seller, with built-in templates, not sample content.
- Tests: `tests/install_legal_documents_test.php`.

Related: docs/memory/commerce/order-legal-documents.md, docs/memory/platform/install-baseline-path.md
