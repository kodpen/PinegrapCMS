---
name: update-manifest-read
description: How pg_vendor_manifest_read() reads a release's manifest.json: the update entry, the language packs (code => file, size, sha256), what drops the manifest, what older sites make of it
module: update
---

## What is the manifest read as?
- `pg_vendor_manifest_read()` (`includes/fn/update.php`): JSON with `schema` 1, `version`, `channel`, `build` ('' when absent), optional `git_ref` ('' when absent; a tag or commit name without a slash, else no manifest) and `artifacts`, a list whose one entry of `kind` `update` gives size (int) and sha256; none or two is no manifest (`manifest_mismatch`).
- The release build's manifest fits ([[release-packages]]); `git_sha`, `min_from_version`, `key_id`, the `full` entry go unread.
- It only reads: whether the bytes are signed is the signature step's answer ([[vendor-api-update-download]]), so nothing read here is used before that step passed.

## How are the language packs read?
- `languages` is code => `file`, `size`, `sha256` (lower-cased), from the entries `{"kind":"language","code":"de","file":"pinegrap_language_de.zip","size":…,"sha256":…}`; an empty array when the manifest names none.
- Shape: `code` is two or three small letters, with an optional part after a hyphen (`pt-br`); `file` is exactly `pinegrap_language_<code>.zip`; size and sha256 as the update entry's. One entry of another shape, or a code named twice, drops the whole manifest, so the update is refused as `manifest_mismatch`.
- A well-formed code that is no pack language of this software is left out and the manifest stands: a later release may add a language, and an older site must still be able to update to it. English and Turkish are left out the same way: they ship in the package.
- The pack languages are `pg_software_language_catalog()` without `en` and `tr`: a new catalogue line is enough.

## What do other readers make of a language entry?
- 2026.4.10 reads no manifest at all: its updater fetches `pinegrap_software_update.zip` by name, so the entries cannot stop its update.
- A 2026.11.0 beta from before this field reads the entry of kind `update` and passes over every other kind.
- `download_assistant.php` (`da_manifest_read()`) passes over them too, a misshapen one included: it installs no pack ([[download-assistant-signature]]).

## Tests?
- `test_vendor_update_manifest_read()` and the `test_vendor_update_manifest_languages…` tests in `tests/vendor_update_steps_test.php`.
