---
name: form-summary-tab
description: The "Summary" tab of Submitted Forms (Forms list narrowed to one form): when the tabs show, ?view=summary, the cards loaded on their own request, each card by field kind, the empty period
module: form_summary
---

## When are the tabs shown?
- Above the list, under the toolbar: "Submissions" and "Summary" as a segmented control of links (`pg_submitted_form_list_view_tabs()`), built by FA2 (#13947) from board S1 (`form-summary-drawing.md`).
- Only while the list is narrowed to one form, or to the pages of one form name, or to one page by the Page filter (`pg_submitted_form_list_summary_pages()`, pure). Not narrowed, several forms checked, a gone page or a content form (the blog form, a collection): no tabs.

## How is the tab kept?
- In the address only: `view_submitted_forms.php?view=summary`. It is never written to the session (`view` and `summary` are skipped by the screen's request loop), so the plain address opens Submissions. A link to it can be shared and reloaded.
- On the tab every toolbar link and form carries `view=summary`: the period arrows (`pg_period_nav()`'s `$query`), Unread, Not answered, Last 24 hours, Unpaid, the advanced filters' toggle and form, the form chooser. The search and the sort menu are not shown: they belong to the rows.
- A filter that leaves one form (the chooser set to [All]) shows the list again with no tabs.

## How are the cards loaded?
- The tab draws the head of the screen and a box `[data-pg-form-summary]`; an inline script fetches `view_submitted_forms.php?summary=cards`, which answers the cards' HTML (`pg_form_summary_cards_html()`) after the list's own access check and filters, 404 when the list is no longer narrowed to one form. The list's rows are not read on the tab, and the list never waits for the summary.
- Its time: `designer/custom-form-summary-read.md`. A failed request shows "The summary could not be loaded. Please reload the page."

## What does each card show?
- The head line "N submissions · <period>" (`pg_list_period_heading()`), then one card per question in the form's order, one column, two from 992 px (`row-cols-1 lg:row-cols-2`). Card head: label (cut at 120, the whole in its title) and "N answers".
- Rating or scale: the average with one decimal in `.pg-figure-value`, stars (hearts) filled to the nearest half beside a star or heart rating, in `fg-emphasis-warning` (Bootstrap 6's name; a test holds every `fg-*` class of the cards to the dist), "of N" beside a numbered rating or a scale; a bar per value with its count.
- Choice (list, radio group, check boxes, picture choice): a bar per option, most first, "count · share"; "Other" is one bar with its five latest texts under it.
- Table question: one card titled by the table's legend, a legend of the columns in the tone colours, each row one stacked bar (`.progress-stacked`, its counts read out in `aria-label`).
- Ranking: the options by average place, first first, the average beside each. Text: the five latest answers cut at two lines and "All answers" (the list). Date, time, file, signature: the head only. Staff-only fields and information blocks have no card; a hidden input has no mark on its row, so it gets a card.
- No submission in the period: the look's empty state (`.pg-card-inner > .ws-empty`) "No submissions in this period."; with the Status filter "Incomplete": "The summary counts sent submissions only, and the Status filter shows incomplete ones." (#16325).

## What draws it?
- Bootstrap's `.progress` themed by the panel, `pg-card`, `pg-figure-value`, `pg-text-*`; the screen's own rule block `.pg-form-summary*` in `backend.src.css` only places things (bar line, legend dot in `var(--pg-tone)`, two-line clamp). Long labels wrap: nothing scrolls sideways at 390 px.

## Where is it tested?
- `tests/form_summary_test.php`: `test_form_summary_tab_pages()`, `test_form_summary_cards()` and the shapes.

Related: docs/memory/ui/form-summary-drawing.md, docs/memory/designer/custom-form-summary-read.md, docs/memory/ui/forms-list-by-name.md
