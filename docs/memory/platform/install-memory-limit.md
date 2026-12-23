---
name: install-memory-limit
description: The installer under the default memory_limit of 128 MB: how the Design step reads the templates, what the light list lacks, the peak of each request
module: install_first_day
---

## How does the Design step read the templates?
- From `pg_design_templates_light()` (`designer/design-template-read-alone.md`), never `pg_design_templates()`: whole, the shipped templates take some 250 MB.
- Symptom before (issue #19290): with `memory_limit = 128M` (PHP's default) `/pinegrap/install/` was a blank page with status 500, "Allowed memory size of 134217728 bytes exhausted" in a file of `includes/design_templates/`.

## What does the light list lack that the step needs?
- The starter kinds of a tile (`data-kinds`, `pg_design_template_starter_kinds()`): they come from the template's `widgets`, which the light list drops. Read from it they are empty, and the installation stops with "The design template could not be prepared in this browser".
