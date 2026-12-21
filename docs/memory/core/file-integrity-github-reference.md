---
name: file-integrity-github-reference
description: Integrity reference from 2026.4.5: the release tag's tree on GitHub (git blob SHA-1), cache, release rules, what 2026.4.4 sites use, cacert.pem refresh, headers read without $http_response_header.
---

## Where does the reference come from?
- `pg_integrity_github_reference()` asks `api.github.com` for a tag's tree in `kodpen/PinegrapCMS` and keeps the blobs under `pinegrap/` in scope. Tags tried: the `git_ref` of `data/update_build.json` (`pg_integrity_build_ref()`), `v<version>` (`pg_integrity_release_tags()`), then the `v<version>-beta.*` tags newest first (`pg_integrity_beta_tags()`, `git/matching-refs`). `v<version>-beta` alone is no tag.
- Betas: the newest three always, older ones while none matches exactly, 12 at most (PF10, `platform/integrity-beta-build-update.md`).
- The files on disk choose among them (#15883): fewest files missing or changed (`pg_integrity_tree_mismatches()`), on a tie the tree listing more files (a newer build that only added files), then the earlier. The build file is not trusted alone: only the updater writes it, so files put in place by hand (FTP, a backup, the old updater) left it naming the build before them and 50 product files read as unknown on a live beta.
- The result is kept under the key the record asks for, whichever tag won, and carries `other_builds`: the paths only the version's other fetched trees list (used by the Quarantine guard). A changed file matches no tag, so it is still reported. Tests: `tests/integrity_beta_reference_test.php`.
- The build file's ref counts on either channel since PR #12232: a site switched back to Stable keeps the beta's files until a stable release replaces them.
- Cached in `data/temp/hash_reference_github.json` under `pg_integrity_reference_key()` (version, plus `@<git_ref>` when a build file names one; no key counts as its version), tested only by `pg_integrity_reference_current()`, shared with the Security Scan (#15868); fetched anew for another key and every 12 hours, so a cache an intruder rewrote is replaced.
- Chosen again early (#15883): when the hourly comparison finds files missing or changed, `check_directory_file_integrity()` asks GitHub again if `pg_integrity_reference_refetch()` allows it (not fetched in this request, `github_attempt` not within the hour for the key); a tree of another tag is saved and the files are compared with it before anything is reported.
- The request uses the update download's certificate checks (`pg_curl_tls()`) and never falls back to an unverified connection.
- Files are compared by git blob SHA-1 (`pg_integrity_git_blob_matches()`): the file as on disk, with CRLF read as LF, or with every line ending CRLF (Git for Windows, FTP in ASCII mode).
- No tag (`not_released`), a truncated tree or no answer: `unable_to_fetch_reference`, yellow in the widget.

## What does a release have to do?
- Nothing for the reference: none is generated or uploaded. The package is built from the tag and the tag is NEVER moved after the release; whatever the tag holds is the reference.
- Sites still on 2026.4.4 and earlier compare their files with `pinegrap_hash_referance[VERSION].json` on kodpen.com (byte-based SHA-256; a local reference not stamped with their own host is replaced by it every 12 hours). Leave the `[2026.4.4]` copy there as it is.

## How does the GitHub fetch read the answer without cURL?
- `pg_integrity_http_get()` opens the address with `fopen()` and takes the status lines from `stream_get_meta_data()['wrapper_data']`. Until #784 it read `$http_response_header`; PHP 8.5 deprecates that variable and reports a read of it when the file is compiled, so `includes/fn/system_status.php` printed "Deprecated" at the top of panel pages although cURL answered every request. `import_design_fetch_once()` reads its headers the same way, and `tests/http_response_header_test.php` fails on any read of the variable outside `includes/dompdf/` (dompdf assigns it before reading, which PHP 8.5 accepts).

Related: `file-integrity-check.md`, `file-integrity-cacert-refresh.md`
