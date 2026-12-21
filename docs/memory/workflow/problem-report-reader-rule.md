---
name: problem-report-reader-rule
description: Who reads a problem report, what a session does with a report's fault or a handed-over batch (bug issue or plan steps), never naming a site, Hostname or installation id
---

## Who reads a problem report?
- Reports are read on the API side, where the site sends them (`platform/problem-report-send.md`). Nothing reads them in this repository.
- Today no `bug` issue is opened from a report (`workflow/decisions-made-product-221.md`). No session goes looking for reports to file.

## What does a session do when it is handed a report's fault?
- One `bug` issue per signature. A signature is the error type, the folded message, the file and the function (`platform/problem-report-summary.md`).
- Search first: an open or closed issue that already carries the signature gets a comment with the new count and version, not a second issue (`gh api -X GET search/issues -f q='repo:kodpen/pinegrapcms "<folded message>"'`).
- The issue then goes out like any other `bug` issue (`test-coordinator.md`): one issue, one worker, one PR with `Fixes #n`.

## What happens when the owner hands over a batch of reports?
- The architect reads them as a whole and sorts the signatures: still in the code, a site's own code, already fixed, by design, slow by what the script does, too few hits to work. The rest becomes a plan of steps, not `bug` issues; model: `platform/problem-report-first-reading.md`.
- A step names the signature, its counts and builds, never a site. A slow screen's step measures on a sandbox before it changes anything, and its PR writes the figures into memory.
- A step whose question a report could not answer says in its PR what the report would have had to hold; whether a report holds more is the owner's, asked by the architect.
- The next hand-over is read against the earlier reading: a signature gone on the builds after its fix is done; one still there gets a step.

## What does the issue carry?
- The signature, the count, the version (with the build where the report has one) and the screen: the panel script the report names (a report never holds a visitor page's address).
- Only what the report already holds in folded form: no line from a raw log.

## What is never written?
- The site, its Hostname, its installation id, or the report's raw text. The repository is public, and any of these ties a fault to a site.
- Nothing of the API side's own workings: how it stores, limits or shows reports, or its screens (`workflow/decisions-made-product-220.md`).
