---
name: ci-runners
description: GitHub Actions runner labels: ubuntu-latest (26.04 since 2026-11-19) for the checks, ubuntu-24.04 and its arm twin for the Docker publish builds, nothing pinned
---

## Which runners?
- `ubuntu-latest`, except the Docker publish builds: `ubuntu-24.04` and `ubuntu-24.04-arm`, one per architecture (docs/memory/platform/docker-image-publishing.md).
- `ubuntu-latest` moved to 26.04 (2026-11-19). A trial on `ubuntu-26.04` (draft PR #888) passed the jobs of its time; later ones were not tried. Nothing is pinned; pin to `ubuntu-24.04` only if a job breaks on 26.04.

Related: docs/memory/workflow/ci-workflows.md
