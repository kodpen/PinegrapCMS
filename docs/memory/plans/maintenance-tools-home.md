---
name: maintenance-tools-home
description: Plan (owner 2026-11-30): the old System Status widget's "Maintenance and tools" rows get a home in Site Settings and a button on the new dashboard's card; TH1 to TH3
priority: 7
---

## What is asked?
- Owner (2026-11-30, the architect's window, a picture of the old System Status widget's "Maintenance and tools" column): "bu araçlar yeni panoda olmadığı ve başka bir yerden de erişilemediği için yeni panoya geçenler tarafından kullanılamıyor".
- What the old widget holds there (`includes/dashboard/widgets/widget_2.php`): checks with a way out (Last Backup, Software Update, Operations Alerts) and tools: Database table scan (Run), Server caches (Clear), CA certificate bundle (its facts, Update), Storage (what the installation holds), Clean Up (Go), Notifications on this device, and the Fix buttons of Web Server Rules and Write Permissions.
- What the new card does (`includes/dashboard/v2/page_status.php`): every check is a chip that links where its row does; a tool has no chip and the card has no column for them. The cache clear has one more door, the Site Settings search (`purge_cache.php`); the table scan and the bundle update have none.
- The comparison of 2026-11-29 (`ui/dashboard-old-new-parts.md`) missed it.
- Priority 7, the architect's: a loss on the new dashboard, above a request at 6.

## Which rule holds after it?
- A maintenance tool lives in Site Settings › Updates and maintenance, in a folded row "Tools" opened as a list, as Scheduled jobs is (`ui/settings-maintenance.md`): each tool a line with its state, its note and its one button, with the widget's confirmation and answer.
- Both dashboards lead there: the new card's head gets "Tools" beside "Changes", which opens Site Settings at that row; the old widget keeps its column as it is.
- One list of the tools in code, read by the widget and by the row, so a tool added later shows in both.
- Who may run a tool does not change: each action keeps the role its server side asks.

## Why there and not on the card?
- Architect (2026-11-30): the card's face is the owner's of 2026-11-10 (`workflow/decisions-made-product-41.md`): only failed checks in sight, and a column of tools would undo it. A tool that lives only on a dashboard is lost again with the next dashboard; Site Settings is found by its search and opens over every screen.

## What must it never do?
- Draw one tool twice on a page with the same ids: the widget's buttons are bound by id (`purge_cache_state`, `database_deep_check_state`, `ca_bundle_update_state`), and the Site Settings dialog opens over the old dashboard.
- Run a tool for a person the widget refuses it to, or show the row to one who may run none of them.
- Change what a tool does, its texts, or the schema.

## Which steps? (tests red first; each waits for the one before it)
- TH1 (M) the list and the row: the tools read from one function (name, icon, note, hint, state, action, who may), the widget drawn from it and unchanged to the eye; the row "Tools" after Storage in the pane and in the registry (chips, search), its closed line naming what asks for attention or "Nothing to do". Opened on a sandbox: each tool run once from the row, also over the old dashboard.

- TH2 (S) after TH1: "Tools" on the new card's head; the chip of a failed check whose way out is a tool (Web Server Rules, Write Permissions) carries its Fix in its panel where it does not already; the greeting's line about the deep database check (`includes/dashboard/brief.php`) names the place a person on the new dashboard has. Opened on a sandbox.

- TH3 (S) close-out after TH2: the facts to `ui/settings-maintenance.md` and a file of the row's own, `ui/dashboard-old-new-parts.md` corrected, this file deleted.

## What is not covered?
- The checks and the score: unchanged.
- A part on a grid card: System Status is not one. `dashboard-card-parts.md` shares no code file with this plan.

Related: docs/memory/ui/settings-maintenance.md, docs/memory/ui/dashboard-system-status-gauge.md, docs/memory/ui/dashboard-old-new-parts.md
