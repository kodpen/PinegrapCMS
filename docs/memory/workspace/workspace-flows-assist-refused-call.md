---
name: workspace-flows-assist-refused-call
description: A refused propose_record or propose_form of a job leaves nothing behind: the changes stand as before the call, so the corrected call is no second record
---

## What stays of a refused call that proposes a whole record?
- Nothing: `ws_assist_proposed_back()` (`includes/workspace/assist_record_new.php`) puts the changes of the answer, the trial's list and the marks of refused fields back as they stood when the call began, also when there were none.
- `propose_record` and `propose_form` send their record field by field through `propose_change`; each keeps `$earlier = $state` before the first field. A new tool that does the same does it too.
- `propose_page` (`ws_assist_pn_tool_run()`) puts its own proposals back since #22603.
- Before, the first field of an article refused for a link nobody had read stayed as half a proposal. The corrected article was refused with "A new record is proposed already", the answer was held back for the half one, and the run used up its steps and ended `partial`.

## What was tried?
- On a sandbox (confirmed 1, 2026-12-28): an article with an unread link, then the same without it, with the old code and the new. `propose_form` was not run there. Test: `tests/job_post_with_cover_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-record-new.md, docs/memory/workspace/job-post-with-cover.md
