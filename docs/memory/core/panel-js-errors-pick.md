---
name: panel-js-errors-pick
description: Which panel JavaScript error signatures the store keeps past 200 and the Site Log card and problem report show past 50: pg_js_error_pick(), a fifth of the places for the newest faults
module: js_errors
---

## Which signatures are shown or kept when there are too many?
- `pg_js_error_pick($entries, $limit)`: a fifth of the places (at least one) go to the newest faults by first seen, the rest to the most counted; shown in `pg_js_error_compare()` order (most counted, newest last seen among equals).
- Why: sorted by count alone, a fault seen once never passed 50 older ones seen twice, so it reached neither the card nor the problem report (#16616).
- Used by the store's cap (200, 40 newest), the Site Log card (50, 10 newest) and the problem report (50, 10 newest).
- The card's note past 50: "Showing N of M errors: the most counted, and the newest faults even when seen once."
- Test: `test_js_errors_full_store_two_new_faults_are_kept_and_shown()` and `test_js_errors_pick()` (`tests/js_errors_test.php`).

Related: docs/memory/core/panel-js-errors.md, docs/memory/platform/problem-report-js-errors.md
