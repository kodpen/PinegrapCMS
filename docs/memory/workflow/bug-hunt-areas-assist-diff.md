---
name: bug-hunt-areas-assist-diff
description: Bug hunt of the difference drawer of an assistant's proposal ("See the difference", assist-diff), 2026-12-08: what was read, fixed and left
---

## What was the area?
- The drawer of `includes/workspace/assist_diff.php`, its script in `assets/js/workspace_assist.js` (`openDiff()`) and the trial's copy in `assets/js/workspace_flow_assist_trial.js`; tests `tests/workspace_flow_assist_diff_test.php`. `assist_card.php` only read.
