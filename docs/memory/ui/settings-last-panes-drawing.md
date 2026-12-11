---
name: settings-last-panes-drawing
description: The sheet of the last six Site Settings panes as folded rows (SEO, Languages, Fediverse, Integrations, Channels, Team; 2026-11-28): the boards, the plan of each, what binds
---

## Where is it?
- `ui/settings-last-panes-drawing/panes.html` (removed once built; in git at `592ad1f18a`): boards A to D on the look's tokens; `?theme=dark` for the dark theme, `?f=<letter>` for one board. `panes-light.jpg` and `panes-dark.jpg` are the whole sheet.
- Nothing on it is a new part: the folded row (`settings-fold-rows.md`), the list row, the connect row, the switch row and the drawer are on the Design examples screen. The sheet shows how the six panes are put together from them.

## What does each board show, and which plan builds it?
- A: the six panes as they open, every part one folded row with its line of state. Languages and Translation is built (#12322, #12341, #12376, #12423): `settings-languages.md`. Team and working hours is built (#12323, #12350, #12386): `settings-team.md`. Fediverse is built (#12330, #12352): `settings-fediverse.md`.
- B: Languages and Translation, "Site languages" opened: a target language as one list row, its fields in a drawer. Built in #12341 and #12423: `settings-languages-open-row.md`.
- C: SEO, "Search engines" opened in one column, and the row asking for attention. Built in #12321 and #12339: `settings-seo.md`, `settings-seo-open-rows.md`.
- D: Team and working hours, "Team members" opened as list rows at desktop width and at 390 px, beside the old table on a phone. Built in #12350: `settings-team.md`, `workspace/workspace-team-settings.md`.

## Which drawn choices bind?
- A row's line is a sentence of state in the person's words, never the card's old description. A pill stands only where the state needs a word: "On", "Not connected", "1 failed", "1 not served", "Closed to search".
- Integrations keeps "Related screens" as a group of quiet links under the rows; it is not a folded row. Built in #12324: `settings-integrations.md`. Channels built in #12344: `settings-channels.md`.
- "Working week" is the name of the row that holds today's "Defaults" card; the card id `pgset-ws-defaults` stays, and "Defaults" stays among its search words.
- A target language and a team member are list rows with "Edit"; the fields sit in a drawer and are saved by the pane's Save (`settings-drawer-card-form.md`). On a phone "Edit" is a pencil button.
- "Remove language" in the drawer's foot marks the language for removal; the row then says "Removed when the settings are saved" with "Undo". Nothing is removed before Save.
- "Add a language", "New template", "New department", "Add a holiday" are quiet with a plus: Save is the pane's one filled button.
- A list inside a row shows five rows, then "Show all N" (`settings-assistants-long-lists.md`).

## What is not drawn?
- The other opened rows: each plan says in words how they are put together from the same parts.
- The sample names, counts and addresses are made up.

Related: docs/memory/ui/settings-fold-rows.md, docs/memory/ui/screen-composition-rules.md, docs/memory/plans/settings-scan-findings.md
