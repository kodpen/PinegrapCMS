---
name: workspace-job-joins
description: Switching the Workspace on puts "Repeating tasks" into the general job's list; where the Workspace is on and nothing runs that job, two settings screens say so with one button
module: workspace_job
---

## When does "Repeating tasks" get into the general job's list?
- When the Workspace is switched on: Site Settings > Features (`features.save.php`, only a save that switches it on) and a design template that needs it (`pg_design_template_feature_switch_on()`), both through `pg_workspace_job_switch_on()` and the one rule ([[scheduled-job-joins-once]]).
- Architect (2026-12-28): a new site whose list never got the job was a fault at launch. Before, the switch brought nothing: no repeating task was handed out and no calendar address read, and no screen said why.
- An installation starts with the Workspace off. Where its design needs it, that step runs after the job list is written (`pg_install_owed_keys()`: `scheduled_checks`, then `design_template`), so the list of a new site stays as it is.

## What about a running site where the job is missing?
- Nothing is ticked by itself and there is no migration step: a job missing while the Workspace was on is one a person switched off.
- One line says it at the top of Workspace > Team and working hours and above the jobs under Scheduled jobs, with the button "Switch the job on" for who may open Updates and maintenance. In Scheduled jobs it goes with the pane's Save (`workspace_job_on`); in Team and working hours the right is asked again (`pg_workspace_job_press()`).
- No line while a server task of its own ran the job lately (`aside` in `pg_cron_job_standing()`). A site that starts each job from the server and has no task for this one reads that, with a link to the job's steps in place of the button.

## Does the Site keeper need this job?
- No: `job.php` carries its runs on and does its upkeep, so its set-up names no missing job.

Test: `tests/workspace_job_test.php`, `tests/settings_job_joined_once_test.php`.
