---
name: unit-test-clock-turn
description: A unit test that compares two runs or two readings of the clock fails when the second, the minute or the day turns between them; how such a comparison is written free of the clock
---

## How does a test compare two runs that carry the time?
- Two runs are never compared whole while a field of them is `time()`, `date()`, `microtime()` or `uniqid()`: the test goes red whenever the second turns between them, on a branch that changed nothing near it.
- The number of the time is replaced by a fixed word on both sides, or the code is given one clock; every other part is still compared.
