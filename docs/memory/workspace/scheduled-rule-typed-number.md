---
name: scheduled-rule-typed-number
description: How a scheduled rule reads the number a count is compared with (1.500 in Turkish is 1500), how rules saved earlier are read, why a flow's box hands it over as a float
---

## How is the typed number read?
- `ws_scheduled_typed_number()` (`includes/workspace/scheduled.php`) reads it with `pg_parse_amount()`: `1.500` is 1500 on a Turkish site and 1.5 on an English one, `1,500` the other way round. `ws_scheduled_rule_input()` and `ws_scheduled_count_number()` both read through it.
- Before (#18516) a comma was only turned into a dot: `1.500` in Turkish became 1.5, and `1.500,50` was refused.
- Marks that group nothing (`1.2.3`), a list and a text are refused: "Give the number the count is compared with."
- An int or a float is a number already read and keeps its value; a caller that has read the text passes a float, never a text.

## How are rules saved earlier read?
- A scheduled action keeps the read number (`value`: a whole count, money in minor units) and the run compares that integer: no saved rule changes meaning. One saved wrongly from `1.500` keeps its 2 until somebody types the number again.
- `ws_scheduled_rules_as_sent()` gives money with two decimals (`1500.50`), which reads the same in every language.
- A flow keeps the text as typed and is read at each run by `ws_flow_condition_count_number()`, unchanged: a Turkish `1,234` stays 1.234. `ws_flow_condition_check()` passes it on as a float; as the text `1.234` it would be read again as 1234.

## Tests?
- `tests/workspace_scheduled_typed_count_test.php`: each language in a PHP process of its own, as `pg_number_separators()` is read once in a process.
