---
name: merge-train-check
description: merge_train.php --check, also run by --land before its push: names each PR of the train whose head moved, whose ready label was taken off, that went back to draft or was closed
---

## What is read again before a train lands?
- `php tools/merge_train.php --check` on the train's branch, and `--land` by itself just before its push: each PR of the train against GitHub at that moment. One that changed is named and the train stops (exit 1), with the commands that build it without that PR.
- Why: a train waits for CI, and in that time a session can push again, or take its PR back because it found a fault. The train would land the old commit (#21738).

## Which head was a PR taken with?
- The second parent of its merge commit "<title> (#n)" on the train. No list is kept. A bot PR taken as a squash names no head: only its state and label are read.

## What counts as a taken-off label?
- The PR has no `ready` label and its events say that one was removed. A PR that never had one may ride after a quiet hour ([[merge-train]]) and is not named.

Related: docs/memory/workflow/merge-train-landing.md, docs/memory/workflow/merge-train-tool.md
