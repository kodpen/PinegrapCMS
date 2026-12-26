---
name: shell-pipefail-early-end
description: Shell scripts and CI steps under pipefail: why `… | grep -q` in a condition takes a match for a failure, what to write instead, which early ends are harmless; #21663
---

## Why not `command | grep -q` in a script with `pipefail`?
- `grep -q` ends at the first match, the command still writing is stopped by the closed pipe, and `pipefail` turns the match into a failure.
- `tools/setup_sandbox.sh` took mysqli for missing that way and asked apt for packages the image has no source for (#21663, PR #21677). `php -m` writes its list in some 57 pieces: on one CPU the old line failed 195 times of 200, on four idle ones never (2026-12-26).

## What is written instead?
- The output read to its end first: `LIST="$(command)"`, then `grep -q … <<< "$LIST"`. Under `set -e` a command that may fail gets `|| true`, or `&&` before the grep where its failure has to count.
- `tests/shell_pipefail_test.php` refuses the old form in `tools/*.sh`, `docker/*.sh` and the workflows.

## Which early ends are harmless?
- A script or CI step without `pipefail` (`set -u` alone; a workflow `run:` with no `shell:` is `bash -e`).
- `… | head -1 || true` inside `$(…)`: the value is kept, the status is not asked.
- `printf '%s' "$value" | grep -q` of one short line: it is one write, done before grep can end. A list of lines is several.
