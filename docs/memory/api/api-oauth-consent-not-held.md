---
name: api-oauth-consent-not-held
description: OAuth consent screen: the one line that names the permissions this site's sign-in application (Application Access) does not hold, what is named and what is not, and who gets the link
---

## Which permissions does the consent screen name as not held?
- Under the presets one line names the boxes that are not on the screen because the site's sign-in application (Application Access, kind `oauth`) does not hold them (#24248). Before, every box but the Workspace's and the Tasks' dropped off in silence and nobody learned why the application could not do that work.
- The same names under every preset, as the boxes are the same under every preset; the chosen preset's own groups come first. What a preset ticks is unchanged.

## What is named, and what is not?
- `pg_oauth_consent_not_held()` (`includes/oauth/rules.php`, pure, `tests/oauth_consent_presets_test.php`): in the person's own rights (`api_owner_scopes()`, which leaves out a module switched off) and wanted by the application, but not in `pg_oauth_ceiling()`.
- One name a group: its write, which brings the read, else its read. So a missing read counts too and makes no second entry.
- Not named: what the account has no right to, what the application did not ask for, `api_missing_never('oauth')` (webhooks), and a group the Workspace and Tasks notice names (`api-mcp-missing-permission.md`).

## Why does an application that asked for a list count as asking for everything?
- The site publishes the ceiling as `scopes_supported`, and an MCP client asks for that list. Read literally, it never asks for what the sign-in application lacks, and the line would never show for a real client.
- `pg_oauth_consent_wanted()`: a request naming no known permission, or all of the ceiling, wants everything; one that names less wants what it names.

## What does the line say besides the names?
- Manager and above (who open `api_settings.php`): a link to Application Access in a new tab, so the request stays open, and that they connect again after ticking. Anybody else: tell the site's administrator.
- While the notice above already says that a permission is ticked in Application Access, the line only adds "It does not hold these either" and, for a manager, the link.
- Names are written by `api_missing_label()`, as the boxes are. More than eight: six are shown, the rest open under "and N more" (`<details>`, no script). A sign-in application made with the Workspace and the Tasks alone lacks 44 on a full site (sandbox, 2027-01-01).
- Drawn by `pg_oauth_authorize_not_held_html()`; another notice of this screen is added to `$preset_note` beside it.

Related: docs/memory/api/api-oauth-consent-presets.md, docs/memory/api/api-mcp-missing-permission.md, docs/memory/api/api-oauth-server.md
