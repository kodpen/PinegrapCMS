---
name: unit-test-module-constants
description: ECOMMERCE, WORKSPACE_ENABLED, ERP_ENABLED in tools/test.php and static caches; a test green in the full run, red with a filter (#16864); what a test brings itself to run alone
---

## Are ECOMMERCE, WORKSPACE_ENABLED and ERP_ENABLED defined in a unit test run?
- The runner defines none of them. `tests/api_notifications_scope_test.php` defines `ECOMMERCE` true at load time (`if (!defined(...))`), so it is undefined for every test file sorted before it and true for every file after it, in every run. The other `define('ECOMMERCE', …)` lines in tests sit inside child scripts run in their own process.
- `WORKSPACE_ENABLED` and `ERP_ENABLED` stay undefined in the runner (`automation_flows_gate_test.php` asserts the Workspace is off).

## Why does a test pass in the full run and fail with a filter?
- Files load in name order and each file's tests run right after it loads. A function that keeps a value in a `static` at its first call keeps the constants of that moment.
- `pg_mcp_tool_guide_line()` keeps `pg_agent_guide_modules_on()`. In the full run the `agent_guide_*` and `api_d*` tests call it first, before `ECOMMERCE` exists, so the store is off for the rest of the run; with the filter `mcp_test` the first call comes after `ECOMMERCE` is true, and store tools end with "Guide: store.".
- Symptom fixed: `test_mcp_tool_from_route` expected the route's description alone and failed only under `php tools/test.php mcp_test` (#16858, fixed by #16864).

## How does a test stay independent of that?
- Never compare a value a cached function gives with one built from the live constants (`pg_agent_guide_modules_on()` read in the test). Build the expectation from the same function (`pg_mcp_tool_guide_line()`), or accept each state the cache may hold and check the rest strictly.
- A test that needs a module on or off passes the modules list itself (`pg_agent_guide_listed($registry, $routes, array('store'))`) instead of defining the constant: a `define()` in a test file changes every file after it.
- A test that branches on `defined('ECOMMERCE') && ECOMMERCE` is fine: it reads the live state on both sides.

## What does a test bring itself?
- Every constant, stand-in function, class or global it reads, set only if it is not there yet (`if (!defined('X')) { define('X', …); }`) and with the value the other tests use, inside the test or in a helper each of the file's tests calls. A filter may run that one test alone: what another test's body defined is then missing, also when that test stands earlier in the same file.
- What a test file defines at its top is there for every later file, filter or not (`unit-test-filter-speed.md`); what a test function defines is not.
- Check a new test by its own name: `php tools/test.php test_<its name>`.

## Is it a fault in the product?
- No: a request defines the constants in `init.php` before any MCP work and never changes them, so the cache always holds that request's modules.
