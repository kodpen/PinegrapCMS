---
name: release-rehearsal
description: Rehearsal of a release with its two built packages: a local release tree, a new install and an update from the ZIPs, on the oldest and the newest PHP; how to run it again
---

## What does the rehearsal try that a test from the source tree does not?
- What a customer gets: the two ZIPs of `.github/release/build_packages.php`, built from a tree without `CLAUDE.md`, `.claude/`, `docs/`, `tools/` and `tests/`, unpacked in an empty folder.

Related: docs/memory/release/release-packages.md, docs/memory/release/upgrade-test-from-tag.md
