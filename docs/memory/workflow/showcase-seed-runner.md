---
name: showcase-seed-runner
description: How tools/showcase/seed.php starts itself again after the settings section (absolute paths, any starting folder) and what a failed section does: message on stderr, non-zero exit code, no later section
---

## Can the showcase seed be started with a relative path?
- Yes, script and `--pinegrap` both, from any folder. The runner changes into the `--pinegrap` folder and starts itself again after `settings`, so it resolves `--pinegrap` with `realpath()` before the `chdir()` and names itself with `__FILE__`, never `$argv[0]`.
- Symptom before (#18204): `Could not open input file: tools/showcase/seed.php` after `[settings]`, and no other section ran.

## What happens when a section fails?
- The run ends there with `[<section>] stopped …` on stderr and a non-zero exit code; no later section starts and the section is not marked done.
- This holds for a section that answers `false`, a fatal error and an `exit()` in the product code it calls: a shutdown function sees that the section did not come to its end.
- A state file that cannot be written also stops the run: without its mark `settings` would start the run again without end.

## Which rule follows for another tool?
- A tool that calls `chdir()` and starts a PHP file by its path uses `__FILE__` or a path resolved before the `chdir()`. On 2026-12-22 no other tool under `tools/` had the fault (`build_install_baseline.php` already uses `__FILE__`).

Related: docs/memory/workflow/showcase-seed.md
