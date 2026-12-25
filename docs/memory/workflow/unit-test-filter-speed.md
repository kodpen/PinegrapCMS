---
name: unit-test-filter-speed
description: php tools/test.php with a filter reads test files as text and loads only those that match, so it answers in seconds; what a test file must then require itself
---

## Why does a filtered run load only some test files?
- `tools/test.php` will read each test file as text and load only those whose name or a test function's name holds the filter. It will also stop comparing the whole function list after each file.
