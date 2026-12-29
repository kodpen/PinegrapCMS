---
name: test-parts-own-tree
description: Why tools/test.php --parts copies the source for each process side by side: a test writes under pinegrap/data while another walks the source; what the copy leaves out, git in it, its cost
---

## Can a test in one part meet what a test in another part writes under pinegrap/?
- No. `--parts` copies the source once for each process side by side (`pg_test_tree_copy()`), and a part runs the `tools/test.php` of a copy no other part is using. `PG_FUNCTIONS_DIR` is then in the copy, so what a test, or the product code it calls, writes under `data/` stays there.
- Symptom fixed (#23199): "RecursiveDirectoryIterator::__construct(): Failed to open directory: No such file or directory" in a test that only reads the source. Some 190 test files walk folders, and other tests make and remove folders under `pinegrap/data/`; a folder that went between being listed and opened threw.
- Why not a shared helper for the walks: it changes some 100 test files, and the next test that walks by itself has the fault again.

## What does the copy leave out?
- `.git`, `/dev`, and in `pinegrap/data/` what belongs to an installation: every folder but the shipped starter backups, and the files in `files/`, `layouts/`, `backups/` and `temp/` but their `.htaccess` (`pg_test_tree_skips()`). The folders themselves are there: without `data/temp`, a test that writes to it failed whenever none before it in its part had made the folder. A test that needs such a file makes it itself.
- `git` still answers in the copy: it has a `.git` of its own with a copy of the index (`pg_test_tree_git()`), since two security scan tests take the shipped files from `git ls-files` and check nothing without it. It holds no objects: `git log` or `git show` fail there.

## What else is different in a run in parts?
- An edit made while it runs is not seen by it: the source is copied when it starts.
- A run without `--parts`, a filtered one too, works in the checkout itself, one test after another.

Related: docs/memory/workflow/test-run-time.md, docs/memory/workflow/unit-test-runner.md
