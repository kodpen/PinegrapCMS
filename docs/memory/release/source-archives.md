---
name: source-archives
description: What GitHub's "Source code" ZIP/tar.gz of a release holds, and the export-ignore list that sets it
---

## What do the "Source code" archives of a release hold?
- GitHub adds them to every release and they cannot be removed; their content follows the root `.gitattributes`.
- `CLAUDE.md`, `.claude/`, `docs/`, `tools/` and `tests/` are `export-ignore`: the archives (and any `git archive`) hold `pinegrap/`, `docker/`, the root entry files, the licences, the READMEs and `.github/`.
- Owner (2026-12-16): the downloaded source holds the product, not the development files. The files stay in the repository and on GitHub.

## Why only these five paths?
- `.github/release/build_packages.php` uses `git archive` and refuses a package that misses a file it expects. The five paths are exactly the ones the release branch drops and the beta packages leave out (`BETA_EXCLUDES`), so both packages are unchanged on both channels.
- Adding another path (say `.github/`) to the list breaks every release build until the vendor's tool ignores export attributes; keep the two lists equal.

## Who else reads the archive?
- The Kodpen hosting platform downloads the tag's Source code ZIP and keeps only `pinegrap/`, `index.php`, `web.config`, `.htaccess` and `license.txt`: never export-ignore those.
