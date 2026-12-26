---
name: campaign-profile-switch-mark
description: The mark of campaign profiles turned into flows is a config_text row, so a restored database is converted again; when the update marks anew, what an earlier beta's file still says
module: campaign_profile_switch
---

## What was the symptom?
- The mark was a file in `data/`, which outlives a restored dump. With the database from before the update put back after the conversion ran, the file still said `done`: the profiles that came back were never turned into flows. A dump from the middle of the conversion stayed at the flows it held.
- Tried on a site of 2026.4.10 with eight profiles: five profiles on and no flow after the restore; now the same five flows and two profiles as without it.

## Where is it now?
- `config_text`, row `campaign_profile_flows`: `<number of rows>|<JSON>`. A state longer than 60000 bytes (the report of a site with several hundred profiles) goes on in `campaign_profile_flows_2`, `_3` …, all written in one statement (`pg_profile_flow_switch_rows()`). Rows past the number are left from a longer state and are not read.
- `pg_profile_flow_switch_state()` reads the table each time, never `pg_config_text()`: a tick reads it again under its lock.

## When does step 11.0.206 mark the conversion due?
- `pg_profile_flow_switch_mark()`: no row, no fitting file and no flow carrying a profile.
- The row says `done`, but its profiles came back (`pg_profile_flow_switch_came_back()`): a flow it counts is not there, or a head is on again and was not saved since. The second happens when a dump of before the update is loaded over the tables: it does not name `ws_flows` and `config_text`, so they stay. Before, such a profile and its live flow both mailed.
- The new mark keeps the chains that have a flow as switched, so none is turned twice; the next tick turns their heads off.
- A row `due` or `running` is left: the general job goes on from it.

## What is a file of an earlier beta still good for?
- Architect (2026-12-26): it is honoured only where the database itself shows the conversion ran (`pg_profile_flow_switch_shown()`): every flow it counts is there and no head came back; one that made no flow is shown by its bell line `profile_flows`. Then its state, the report with it, is copied into the row.
- Else it says nothing and the profiles are marked. It is never written or deleted; Security Scan still knows it.
- With a flow there but neither row nor file nothing is marked: nobody can say whether the conversion had ended.

## Does another step of 2026.11.0 keep its mark in a file?
- No (2026-12-26, every one of the 381 steps followed through its calls, and the files a real update writes listed). 11.0.388 only deletes the search index job's place in `data/temp`, its own mark is in `config_text`; 11.0.32 writes theme files, which are content; 11.0.301 reads the installer's restore state.

Related: docs/memory/core/campaign-profile-switch-writer.md, docs/memory/release/long-steps-place-in-database.md
