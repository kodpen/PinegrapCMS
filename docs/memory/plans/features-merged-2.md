---
name: features-merged-2
description: Plan (owner 2026-12-22), second file of the merging steps: the log screens share period, search, figures, clear button and failure notice; one read and one card of a person; LG, PN steps
priority: 6
---

## What is asked?
- As `plans/features-merged.md`: steps the architect wrote from a census of plan `merge-candidates-census`. A step reads its census first; it changes nothing a person may do but where a line here says so.

## Log screens (census `ui/log-screens-merge-census.md`, `-twice.md`, `-proposal.md`)
- LG1 (M) Period, filters and figures of the Performance Log, the Firewall Log and Sends: one helper for the rolling periods, one that checks filters against their choices, one that writes the address without defaults; Sends' way wins (`pg_filter_select()`). Their figure cards are `pg_report_figures_html()`. Each screen keeps its address names, Sends its 90 days.
- LG2 (S) after LG1: `pg_list_table_search_box()` in the log screens that write the box by hand, `pg_log_search_term()` in the Firewall Log, whose UTF-8 repair moves into it first. The Firewall Log's two boxes become one: nothing found today stops being found, and the figures' and the mails' links still open their rows.
- LG3 (M) after LG2: one clear button (the toolbar's overflow menu, asked with `data-confirm-content`) and one check, `pg_log_clear_allowed()`, for the Performance, Firewall and 404 logs: `MASS_DELETION == true || USER_ROLE < 1`, the rule of `workflow/decisions-made-product-21.md`. A manager or designer no longer clears the Firewall Log or the 404 Log. The Site Log keeps its own delete controls: nothing gets wider.
- LG4 (M) after LG3: one notice for a read that did not finish and one for a missing table; a figure shows a dash, never a zero. The Performance Log's way wins. Starts once the two faults the census names on these notices are fixed.
- LG5 (M) after LG4: the Site Log's period keeps its quick choices; its six selects give way to the panel's date fields.
- LG6 (S) Flow runs: the two side lists share one load, "more" and retry; each keeps its row's words.
- Not built: one "Logs" screen; a list of runs across all flows (a new screen nobody asked for).

## A person's records (census `core/person-records-merge-census.md`, `-links.md`, `core/person-records-merge-proposal.md`)
- PN1 (M) One read, `pg_person_records($type, $id, $viewer)`, grown from `ws_customer_link_tokens()`: the contact, its users and accounts, and what the viewer may see of each. A row the viewer may not open is named by its kind.
- PN2 (M) after PN1: one card "Connected records" on Edit Contact and Edit User, in the look of Edit User's contact card; the ledger line is written once. The record tied directly to the open one (a contact's own user) keeps its name as plain text when the reader cannot open it, by an option of `pg_person_records()`; the Workspace keeps the kind only.
- PN3 (M) after PN2: the same card on Edit Account and in the ERP drawer; the search and Unlink stay beside it. A clerk without the contacts right sees the card by `decisions-made-product-280.md`: a linked contact in full, an unlinked one by name and company.
- PN4 (S) One name of a contact: `pg_contact_heading_name()`; the ERP, Workspace, flow and File Manager copies call it. `pg_contact_display_name()` of public pages stays.
- PN5 (S) One "contact of this e-mail address" function. When several contacts share the address, the pick most callers make today wins; the PR counts them and names the callers that change.
- Not built: an e-mail kept in step between a user and its contact; a guest tied to a contact (a column, the owner's).

## Close-out
- With `plans/features-merged.md`. The calendars are in `plans/features-merged-3.md`.

Related: docs/memory/plans/features-merged.md, docs/memory/workflow/decisions-made-product-21.md
