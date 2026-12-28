---
name: problem-report-at-install
description: The installer's Summary step asks "Send a problem report to Kodpen", ticked, Send it as on Anonymous; how the answer is kept until the versions ran, and what a backup, the command line and hosting do
module: install_owed, problem_report_send
---

## Where does the installer ask for the problem report?
- On the Summary step, under the rows and above Install, for a new site: the group "Problem report" of Site Settings › Update channel, from the same function (`pg_problem_report_question_html()`), the switch ticked and Send it as on Anonymous.
- Owner (2026-12-28): the report starts ticked at installation and the person may untick it. Sites that exist keep their setting; no update step touches it.

Related: docs/memory/platform/problem-report-question.md, docs/memory/platform/problem-report.md, docs/memory/platform/install-owed-steps.md
