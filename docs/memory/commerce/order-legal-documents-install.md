---
name: order-legal-documents-install
description: Which new sites start with the checkout legal documents on: the language chosen at the installation, on every path (template, "later", classic sample site, command line); backup and upgrade off
module: install_owed
---

## Which new site starts with the legal documents on?
- One installed in Turkish. The owed step `legal_documents` (`includes/fn/install_owed.php`) sets `config.ecommerce_legal_documents = 1` after the upgrades when `pg_legal_documents_on_for_new_site()` says so (PR #798); the template columns stay NULL and read the built-ins.
- Every other language, a restored backup and an upgrade start off.

## Which language does the step ask with?
- The language chosen at the installation, on every path: a design template, "later", the classic sample site (which loads the English `english_default` folder) and the command line (`PG_INSTALL_STARTER=turkish_default`, or `english_default` with `PG_INSTALL_LANGUAGE=tr`).
- `install/index.php` keeps it as `owed.chosen_language` (`pg_install_owed_chosen_language()`: the posted `default_software_language`; '' for a backup). The step reads `pg_install_owed_legal_language()`; a state kept without the field reads `owed.language`.
- Only this step reads it: the classic path's other owed steps keep `owed.language`, the folder's English.

## What was wrong before?
- A Turkish classic sample site, on the screen or with `PG_INSTALL_STARTER=turkish_default`, stayed off: the owed language was the folder's `en` (#14993, fixed by PR #15064).

## Why?
- Architect (2026-12-11): the checkout legal documents follow the language chosen at the installation on every new-site path; only the legal documents step changes. They are a setting the Turkish distance selling rules ask of the seller, with built-in templates, not sample content.
- Tests: `tests/install_legal_documents_test.php`.

Related: docs/memory/commerce/order-legal-documents.md, docs/memory/platform/install-baseline-path.md
