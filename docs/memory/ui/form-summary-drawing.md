---
name: form-summary-drawing
description: Drawing of a form's answers summary in words, board S1: the "Summary" tab of Submitted Forms narrowed to a form, one card per question by the field's kind
---

## What is it?
- The drawing the owner chose (2026-12-04, agent channel message 356, `workflow/decisions-made-product-161.md`), line by line. Built by FA1 and FA2 (#13947): the read `designer/custom-form-summary-read.md`, the tab `form-summary-tab.md`.

## Board S1: the "Summary" tab
1. Submitted Forms narrowed to one form shows two tabs above the list: "Submissions" (today's list, unchanged) and "Summary". Not narrowed, or narrowed to a content form (the blog form, a collection): no tabs.
2. The tab follows the list's period and filters; its head line reads "128 submissions · Last 30 days".
3. One card per question in the form's order, two columns from 992 px, one below. Card head: the field's label and "N answers".
4. A star rating or a scale: the average in the large figure style with one decimal ("4,3"), the stars or "of 10" beside it, and under it one bar per value with its count.
5. A list, a radio group, check boxes, a picture choice: one bar per option, most first, with its count and share; "Other" is one bar, its texts under it as in line 8.
6. A table question: one card, one line per row with its answers as one stacked bar and a legend.
7. A ranking: the options by their average place, first place first, the average beside each ("1,8").
8. A text or a long text: the five latest answers, each cut at two lines, and the link "All answers" that opens the list.
9. A date, a time, a file, a signature: "N answers" only. A staff-only field and a hidden field have no card.
10. No submission in the period: the look's empty state with "No submissions in this period."
11. A phone: the cards one under the other, bars the full width, nothing scrolls sideways.

Related: docs/memory/ui/form-summary-tab.md, docs/memory/ui/submitted-forms-answered-filter.md, docs/memory/ui/screen-composition-rules.md
