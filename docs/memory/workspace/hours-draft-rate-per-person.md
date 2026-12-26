---
name: hours-draft-rate-per-person
description: A rate for each person on the invoice draft made from a channel's time (task_time_rates.php): the boxes, which lines they make, the line's key, what is kept
---

## How does it work?
- "Create an invoice draft" lists the people whose unbilled time the two days hold, each with a box (#21226). An empty box takes "Hourly rate", shown in it, so one rate and one press still make the draft as before. One person alone gets no box.
- The rate for all may stay empty when everybody has their own. A person whose time was written after the form was opened takes the rate stored for them, else the rate for all. A box of 0 is a rate.
- One line a task while all rates are the same figure; one line a task and person as soon as two differ. The form says which before the press; the server decides (`ws_task_time_bill_lines()`).

## What marks a person's line?
- `source_line` holds 16 characters: `t`, the task in base 36 padded to seven, `u`, the person the same way (`ws_task_time_line_key()`). `erp_source_line_task()` and `erp_source_line_person()` read it; a line of everybody's stays `task<id>`.
- A person's line taken off, or given back whole, frees that person's time alone (`ws_task_time_lineless()`).

## Where is a rate kept?
- What is typed on the form belongs to that draft. The boxes open with the stored rates of the person, the customer and the channel (`hours-stored-rates.md`).

Tests: `tests/workspace_rate_per_person_test.php`.
