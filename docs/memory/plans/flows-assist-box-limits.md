---
name: flows-assist-box-limits
description: Plan flows-assist-box: the limits the "Complete with an assistant" box owns (instruction, memory texts, records and changes a run, turns, time, decision closing, tokens)
---

## Which limits does the box own? (constants in `flow_assist_box.php`)
- Instruction: `WS_ASSIST_INSTRUCTION_MAX` 4,000 characters. Memory texts handed over: `WS_ASSIST_MEMORY_MAX` 8,000 characters in all.
- Records a run: `WS_ASSIST_RECORDS_MAX` 50, default 20, as `WS_FLOW_LOOP_ITEMS_MAX`.
- Turns of the assistant: `WS_ASSIST_STEPS_SINGLE` 12 for one job, `WS_ASSIST_STEPS_RECORD` 6 for each record of a list.
- Changes a job: `WS_ASSIST_CHANGES_DEFAULT` 20. A job's proposals count against this, not against `WS_PROPOSALS_PER_HOUR` or `WS_CHANGES_PER_ANSWER`.
- Time a job may work: `WS_ASSIST_TIME` 30 minutes; what is left then stays for the next run.
- A decision closes after `closes_in` hours, default 24, between 1 and 720 as the "Ask for approval" box.
- Tokens: today's counters only (`pg_ai_quota()`, a model assistant's `token_limit`); a refusal there ends the job as "Left unfinished". A budget per box comes with the Limits tab.
- The Limits tab (Phase 2) makes these settings of the box; until then they are the defaults a job is started with and its `config` keeps.
