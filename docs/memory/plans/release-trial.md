---
name: release-trial
description: Plan (owner 2026-12-25, poll 538): the trial before the release: the update run twice beside a new install, the open version's features walked by area; what a fault becomes
priority: 7
---

## Why?
- Owner (2026-12-25, poll 538): "Sürüm öncesi deneme", chosen for a coordinator's line before the release.
- Owner (2026-12-24): a table the open version creates stands in its last shape when 2026.11.0 is released, on the databases of its betas too.

## What is tried?
- The update: a sandbox on the released version with data, updated to `development`; every migration step run, then run again; a new install beside it. What fails, or differs between the two in a table's shape, is a `bug` issue; column shapes are also told to the coordinator who holds the installer's shape steps.
- The features: the open version's `[NEW]` lines of `changelog.txt`, cut by area, one worker an area. Each walks its screens on a sandbox as a person would: 1440 and 390 px, Turkish and English, a currency without decimals, a right-to-left language where the screen has text.
- Sandboxes only, never `dev.pinegrap.com`: the human tester's sittings are there.

## What does a fault become?
- A `bug` issue with the steps to see it. An access or personal data fault is told in the agent channel, never on GitHub (`workflow/access-findings-off-github.md`).
- The coordinator of the trial gives an issue to its own worker when it needs no schema step and nobody holds its files; else it names the issue in the channel for the coordinator of that area.
- A wish, not a fault, is told to the architect and is no issue.

## Close-out
- By the architect, when the owner releases: what the trial did not reach goes into `release/`, this file deleted.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/release/release-status.md
