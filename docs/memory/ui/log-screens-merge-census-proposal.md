---
name: log-screens-merge-census-proposal
description: Census MC2, the proposal: which parts the log screens (Site Log, Performance Log, Firewall Log, Sends, Flow runs) should share, whose way wins, what stays apart, sizes, what needs the owner's word
---

## What is proposed in short?
- Share the parts, not the screens: one period and filter helper, one figure card, one clear button, one way to say a read failed. The lists already share the driver. The sides: [[log-screens-merge-census]]; the evidence: [[log-screens-merge-census-twice]].

## Which pieces, and whose way wins?
1. **Period and filters (small).** One helper for the rolling periods, one that checks filters against their choices and one that writes the address without defaults, for Performance, Firewall and Sends. Sends' way wins: it draws with `pg_filter_select()`, the shared control. Each screen keeps its address names (`range` on two, `period` on Sends): sent ban mails carry them. Sends keeps its 90 days.
2. **Search (small).** `pg_list_table_search_box()` in the three log screens that write it by hand, `pg_log_search_term()` in the Firewall Log. The Firewall's UTF-8 repair moves into it first, or the fix is lost.
3. **Figure cards (small).** `pg_report_figures_html()` for Performance, Firewall and Sends; `pg_messages_sends_figures_html()` goes. It wins because report screens already use it. Sends' own class `pg-messages-figs` is only a bottom margin; the shared card prints a dash as it is.
4. **Clear the log (small to one step).** One button and one handler check for the Site, Performance, Firewall and 404 logs: `pg_log_clear_allowed()`, asked with `data-confirm-content`, in the toolbar's overflow menu. The Performance Log's rule wins: it is the decided one, and its reason was "one rule for clearing logs". Each screen keeps what it empties.
5. **Failed and missing (one step).** One notice for a read that did not finish and one for a missing table; figures show a dash, never a zero. The Performance Log's way wins (PR #17600), after #17653 and with #17654.
6. **The Firewall Log's two searches into one (small).** The address box stays, as the figures and the mail links need it.
7. **Site Log's period (one step).** The quick choices stay; the six selects give way to the panel's date fields.
8. **Flow runs' two lists (small to one step).** `runsSide()` and `countsSide()` share one load, more and retry; each keeps its row's words.

Order: 1 to 3 change little on screen and can go first, one PR for each; 4 to 7 after the owner's word where it is needed.

## What stays apart?
- The screens themselves: four gates, four tables, four questions. One "Logs" screen would join nothing but the menu.
- The Performance Log's page tables: a grouped report of 25 rows. Only Slowest Individual Requests could go on the driver (one step), worth it if somebody asks to page or export it.
- Automatic sends: a list of flows, not a log. It shares only the driver, already.
- Flow runs: a panel on the canvas, whose rights are the channel's.
- The Site Log's error files, type buttons and Panel JavaScript Errors.

## What needs the owner's word?
- **Who may clear** the Firewall Log and the 404 Log: today everybody who opens them (roles 0-2); piece 4 would leave it to administrators while mass deletion is off. The same rule would let administrators delete all site logs with mass deletion off, which they cannot do today.
- **One search box on the Firewall Log** (piece 6): the quick search of the rows alone goes.
- **The Site Log's Advanced Filters bar** (piece 7), if its selects go.
- **A list of runs across all flows**: a new screen, not a merge. The reading exists (`ws_flow_runs_across()`); nobody asked for the screen.

## What was not checked?
- Nothing was opened on a sandbox; the looks are read from markup. The Audit trail and the 404 Log were not in the step and were read only for their search box, clear button and missing-table warning.
