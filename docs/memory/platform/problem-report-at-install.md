---
name: problem-report-at-install
description: The installer's Summary step asks "Send a problem report to Kodpen", ticked, Send it as on Anonymous; how the answer is kept until the versions ran, and what a backup, the command line and hosting do
module: install_problem_report, install_owed, problem_report_send
---

## Where does the installer ask for the problem report?
- On the Summary step, under the rows and above Install, for a new site: the group "Problem report" of Site Settings › Update channel, from the same function (`pg_problem_report_question_html()`), the switch ticked and Send it as on Anonymous.
- Owner (2026-12-28): the report starts ticked at installation and the person may untick it. Sites that exist keep their setting; no update step touches it.
- A backup hides the group (`pg_install_update_review()`) and keeps the choice it holds. Hosted and demo mode: not drawn, nothing saved.

## How does the answer reach the site?
- `config_text`, where the choice lives, is made by a version step, so the answer waits: `pg_install_problem_report_answer()` writes it into the run's state (`data/temp/restore.json`, `problem_report` 0, 1 or 2) and into `owed.answers`; the owed step `problem_report` saves it once the versions have run (`install-owed-steps.md`).
- Off writes no row, as a site never asked. On also makes the installation id, and the result list names it: "Switched on the problem report to Kodpen", Anonymous or With domain.
- The hidden `problem_report_question` tells unticked from never asked: a form without it (the command line, an older page) leaves the report off.

## What keeps the choice before the site is in place?
- The form's own answer first, then the stopped run's state, then ticked (`pg_install_problem_report_open()`). So Back, another language and a run refused by the server keep it, and an installation stopped half way opens with what was chosen.

## What does the command line do?
- Off unless `PG_INSTALL_PROBLEM_REPORT` is `anonymous` or `domain`; any other value is refused with exit 2. `docker/docker-compose.yml` passes it on.

## How is it tested?
- `tests/install_problem_report_test.php`, `tests/install_owed_test.php`, `tests/install_cli_test.php`. A sandbox installation must never send: point `api.kodpen.com` to nowhere or leave the job off.

Related: docs/memory/platform/problem-report-question.md, docs/memory/platform/problem-report.md, docs/memory/platform/install-owed-steps.md
