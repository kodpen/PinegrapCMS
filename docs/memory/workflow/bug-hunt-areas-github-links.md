---
name: bug-hunt-areas-github-links
description: Bug hunt of 2026-12-05 in the Workspace's GitHub repository links (#13814): three faults fixed, one bug issue (#13820), what read clean
module: github_links
---

## What was read?
- `includes/workspace/github_links.php`, `includes/fn/github_links.php`, `github_webhook.php`, the Repository links card on GitHub's page of Connections, the GitHub repositories row of Site Settings › Channels, the Activity tab's repository block and `tests/github_links_test.php`.

## What was found and fixed?
- Mentions: a pull request title, branch or run title typed `@everyone`, `@name` or `<@user:N>` mentioned people or called an agent in the channel, as the link's maker. `pg_github_line_text()` now removes people tags and turns a typed mention's @ into ＠.
- Archived channel: Remove of its link answered "That link could not be found." (the gate was `ws_can_post_channel()`), and a private archived channel's link left the card. Now `ws_github_link_seen()` (read access, or channel deleted) gates the card, Remove and the counts; a delivery says the channel is archived.
- Remove always said the webhook was deleted; now it says when GitHub kept it, with the reason (`pg_github_hook_gone()`).

## What became an issue?
- #13820: a channel with two linked repositories mixes both in the Activity tab, and a label line links to the first repository's pull request; the line has no repository, so the fix needs a decision.

## What read clean?
- Signature check (constant time, empty secret never matches), delivery id and idempotent insert, body size cap, the 401 answer alike for unknown link and wrong signature, the line formats and their read-back, repository parsing, label folding, hook request, save rollback on a refused hook.
- Not a fault: a failed delivery insert never answers "duplicate", because a failed query stops the request in `pg_db_run()`.
