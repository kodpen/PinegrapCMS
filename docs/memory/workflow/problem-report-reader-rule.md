---
name: problem-report-reader-rule
description: Who reads a site's problem report and what a session here does with a report's fault: one bug issue per signature, searched for first, never naming a site, a Hostname or an installation id
---

## Who reads a problem report?
- Reports are read on the API side, where the site sends them (`platform/problem-report-send.md`). Nothing reads them in this repository.
- Today no `bug` issue is opened from a report (`workflow/decisions-made-product-221.md`). No session goes looking for reports to file.

## What does a session do when it is handed a report's fault?
- One `bug` issue per signature. A signature is the error type, the folded message, the file and the function (`platform/problem-report-summary.md`).
- Search first: an open or closed issue that already carries the signature gets a comment with the new count and version, not a second issue (`gh api -X GET search/issues -f q='repo:kodpen/pinegrapcms "<folded message>"'`).
- The issue then goes out like any other `bug` issue (`test-coordinator.md`): one issue, one worker, one PR with `Fixes #n`.

## What does the issue carry?
- The signature, the count, the version (with the build where the report has one) and the screen: the panel script the report names (a report never holds a visitor page's address).
- Only what the report already holds in folded form: no line from a raw log.

## What is never written?
- The site, its Hostname, its installation id, or the report's raw text. The repository is public, and any of these ties a fault to a site.
- Nothing of the API side's own workings: how it stores, limits or shows reports, or its screens (`workflow/decisions-made-product-220.md`).
