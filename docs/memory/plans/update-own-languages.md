---
name: update-own-languages
description: Plan (owner 2027-01-01, poll 14736): the update package leaves out the panel languages a site does not use; a language comes as a signed pack when it is chosen and after an update; steps UL1-UL6
priority: 7
---

## Why?
- Owner (2027-01-01, agent channel poll 14736): "İkisini de beklesin": the release waits for this plan and for the classic page types.
- German, Spanish and French are 9.2 MB of a 68 MB update package. A 2026.4.10 site holds the package in memory: at 128M 68.4 MB broke 23 of 300 downloads, 59.9 MB none (`release/update-package-size.md`). The three are new in 2026.11.0, so no released site uses them.

## What holds for every step?
- A pack language is a language of `pg_software_language_catalog()` other than English and Turkish: `de`, `es`, `fr` today. Turkish stays in the package: released sites run on it.
- A manifest with no language entry and a package that holds the folders behave as today.
- A pack is trusted as the update is: named in the signed `manifest.json` of the site's own release with its size and SHA-256, fetched under `pg_vendor_update_url_ok()`, checked with `pg_vendor_release_keys()`. Never from a tag's tree.
- A pack writes only `includes/local/<code>/*.json`; any other entry refuses the whole pack. Nothing is deleted: a folder older than the software keeps working, a key it lacks reads English.
- The full package keeps every language. No schema.

## What is the owner's part?
- The package tool is the vendor's, copied byte for byte (`release/release-packages.md`). It leaves `pinegrap/includes/local/<code>/` of the pack languages out of `pinegrap_software_update.zip`, builds `pinegrap_language_<code>.zip` and lists each in `manifest.json` as `{"kind":"language","code":"de","file":…,"size":…,"sha256":…}`; the workflow uploads the packs before the manifest.
- Owner (2027-01-01, poll 14744): "Bu sürümde değişmesin": 2026.11.0 is built full, as he said on 2026-12-25. The steps land in it; a site changes once a later release lists packs.

## How are the screens put together?
- Site Settings › General, "Software Language": every catalogue language the column stores is offered; one whose wording is not on the site carries "downloaded when saved" after its name. Save fetches the pack first; if that fails the language stays as it was and the notice gives the reason.
- System Status: a row "Languages", a line for each pack language on the site: its name, then "Up to date" or "Older than the software" with a quiet "Update". A site with none has no row.

## Which steps are there? (claim as `[plan:update-own-languages] UL1 — …`)
- UL1 (S) `pg_vendor_manifest_read()` also returns `languages` (code => file, size, sha256); a language entry of another shape drops the manifest. Pure, red tests first.
- UL2 (M) after UL1: `pg_language_pack_install($code)` in a new `includes/fn/language_packs.php`: manifest and signature of the installed release, the pack into `data/temp` capped at the pinned size, SHA-256, the entry names, then `pg_extract_archive()`; a stamp in `data/` (code => version, build). Refusal texts and security events as the update's; tests with the test keys. The API cannot name the installed release's manifest: stop, tell the architect.
- UL3 (M) after UL2: the two screens. Screen check.
- UL4 (S) after UL2: after an update every pack language on the site with an older stamp is fetched again; a failure leaves its row "Older than the software" and the update complete.
- UL5 (S) after UL1: the integrity check and the Security Scan do not call a pack language's files missing when its folder is not on the site; a folder on the site is compared as today.
- UL6 (S) after UL3 to UL5: a sandbox on 2026.4.10 updated with a package built without the three folders and a manifest signed with a test key: German fetched, the check green, a changed pack refused.

## Close-out
- By the architect: rules to `platform/` and `release/`, file deleted.

Related: docs/memory/core/software-languages.md, docs/memory/platform/vendor-api-update-download.md
