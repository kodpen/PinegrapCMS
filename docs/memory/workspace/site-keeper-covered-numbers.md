---
name: site-keeper-covered-numbers
description: When a run of digits in a visitor's text is covered for the Site keeper as a card's or an identity number, what that costs in lists of prices and tracking numbers, how far it may be narrowed
---

## Which run of digits is covered?
- Architect (2026-12-31): in doubt it is covered. If any part of a run of digits (blanks, dashes and points between them) passes as a card's or an identity number, the whole run is covered (`ws_keeper_number_held()`). Memory finds a card by the same rule, without the identity number (`channel-memory-secrets.md`).

## What does it cost?
Measured on 4,000 random texts of each kind (confirmed 1, 2026-12-31); accepted by the architect, "it lands as it is". Before is the rule until #23835.
- Five four-digit prices side by side: 23.9 % covered (before 2.1 %).
- A tracking number of 18 digits: 23.9 % (before 9.2 %).
- Two dates joined by a dash: 4.0 % (before 2.0 %).
- Memory refuses 4.8 % of such lists of five prices (before 0 %).

## May it be narrowed later?
- Only a part with digits touching it on BOTH sides may ever be let through, and the closed list of `tests/helpers/numbers_beside.php` stays at 225 of 225 covered.
