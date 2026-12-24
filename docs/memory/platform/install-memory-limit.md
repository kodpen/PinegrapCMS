---
name: install-memory-limit
description: The installer under the default memory_limit of 128 MB: how the Design step reads the templates, what a thinned one lacks, the measured peaks
---

## How does the Design step read the templates?
- From `pg_install_ui_design_templates()` (`includes/install/design.php`), never `pg_design_templates()`: whole, the shipped templates take some 250 MB. It reads one file at a time, keeps the thinned template (`designer/design-template-read-alone.md`) and its `starter_kinds`.
- Symptom before (issue #19290, PR #19310): with `memory_limit = 128M` (PHP's default) `/pinegrap/install/` was a blank page with status 500, "Allowed memory size of 134217728 bytes exhausted" in a file of `includes/design_templates/`.
- After each file `gc_collect_cycles()` frees the circular references a whole template leaves (some 4 MB); `pg_design_templates_light()` does the same. Measured on PHP 7.1 without OPcache: `functions.php` alone 72 MB, the step's peak 124 → 119 MB of 128.

## Why not `pg_design_templates_light()`?
- A tile's starter kinds (`data-kinds`, `pg_design_template_starter_kinds()`) come from the template's `widgets`, which the light list drops. Read from it they are empty, and the installation stops with "The design template could not be prepared in this browser".
- A second read of every template for the kinds doubles the time without OPcache (1.39 s against 0.75 s).

## What does each request need?
- Sandbox, PHP 8.3, `memory_limit = 128M`, the peak in MB, with OPcache / without: the installer's page 28 / 101, a template's preview 12 / 87, the installation's POST 46 / over 128.
- Without OPcache every PHP file's code counts against `memory_limit`; that is what the second number is made of.
- With OPcache the installation finished for a shop template, one without a shop, "standard" and "later".
- Without it the POST with a template stopped in `includes/workspace/bootstrap.php`, which `upgrade_2026_11_0_ws_channel_owner_gone()` loads even with no channel member to look at (133 MB at 256M). The command-line installation of `english_default` peaked at 127 MB.

## Which test holds it?
- `tests/install_memory_limit_test.php` reads the step's list in a process of its own with 128 MB.
