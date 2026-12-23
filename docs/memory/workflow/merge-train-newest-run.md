---
name: merge-train-newest-run
description: The merge train judges a commit's checks by the newest run of each check name; --list ends with "Ready but left out" naming each ready PR not taken and why (#12566)
---
# Merge train: the newest run of each check

## Which check runs decide whether a head is green?
- The newest run of each check name, the highest run id, completed as success, neutral or skipped; the channel report jobs of [[merge-train]] left out. An older run of the same name, failed or cancelled, decides nothing. A run without a name always counts.
- A run that was only skipped decides only when every run of its name was skipped. A draft marked ready within seconds starts its skipped run and the real one together, and the skipped one can get the higher id: a red check then read as green (#18616). A red result stays red after a later skipped run, since the commit is the same: push a fix or re-run the check.
- `merge_train_gating_runs()` in `tools/merge_train.php` does the picking, so the same reading holds in `merge_train_checks_green()`, `merge_train_checks_state()`, a train's state for `--wait` and the eligible time ([[merge-train-order]]).

## What if every run on the head was only skipped?
- Then the head has no check yet: `running`, `stuck` after half an hour, and "no checks yet" in `--list`, never green. Right after a train's push its two skipped `screen check (PR body)` runs can stand alone before the PHP and install runs exist; the waiter called train #18713 green at that moment.
- No head to `development` is rightly skipped whole: `php-checks.yml` and the first job of `install-check.yml` really run on every ready PR and every train, a docs-only one too (125 heads read on 2026-12-23).

## Why?
- `screen-check.yml` runs again when a PR body is edited and keeps every run on the same head. Before #12566 one failed `screen check (PR body)` on the first body kept the corrected PR out of every train: on 2026-11-29 seventeen ready PRs waited seven to eleven hours while newer PRs rode.

## How does the merging session see a ready PR passed over?
- `--list` ends with "Ready but left out:", one line per open PR to `development` that carries the `ready` label and is not taken (number order): `#<n>  <reason>  <title>`, or `none`.
- Reasons: `draft`, `from a fork`, `check not green: <name> <conclusion>`, `checks running: <names>`, `no checks yet`, `waits on the owner's approval (<where>)`. A PR an open train carries, or one in "A later train", is taken, not left out.
- A conflict is not a reason here: `--list` does not test merges; `--build` reports a conflict when it meets one.
