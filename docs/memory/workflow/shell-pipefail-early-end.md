---
name: shell-pipefail-early-end
description: Shell scripts under pipefail: why `… | grep -q` or `| head` in a condition can take a match for a failure, and what to write instead; #21663
---

## Why not `command | grep -q` in a script with `pipefail`?
- `grep -q` ends at the first match, the command still writing is stopped by the closed pipe, and `pipefail` turns the match into a failure. Read the output to its end first: `LIST="$(command)"`, then `grep -q … <<< "$LIST"`.
