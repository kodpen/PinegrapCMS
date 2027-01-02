---
name: lsphp-job-times
description: A job started by lsphp in a crontab line has a job's times, not a web request's: model calls, MCP servers, carried requests, the wait for the database and font files ask pg_command_line() (#24337)
---

## Which time does a job have that `lsphp` runs?
- The same as under `php`: every place that gives a job more time than a web request asks `pg_command_line()` (`answer-first-lsphp.md`), never `PHP_SAPI === 'cli'`, which is false for `lsphp job.php`.

Related: docs/memory/platform/answer-first-lsphp.md, docs/memory/platform/senders-wait-for-database.md
