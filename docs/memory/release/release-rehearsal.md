---
name: release-rehearsal
description: The rehearsal of a release with its two built packages on one machine: a local release tree, both ZIPs, a new install, an update from the last release, the oldest and the newest PHP; how to run it again
---

## What does the rehearsal try that a test from the source tree does not?
- What a customer gets: the two ZIPs of `.github/release/build_packages.php`, built from a tree without `CLAUDE.md`, `.claude/`, `docs/`, `tools/` and `tests/`, unpacked in an empty folder.

Related: docs/memory/release/release-packages.md, docs/memory/release/upgrade-test-from-tag.md
