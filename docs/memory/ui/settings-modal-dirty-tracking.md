---
name: settings-modal-dirty-tracking
description: How the settings dialog decides "unsaved changes": two-question criterion, snapshot(), baseline in paint(); the question before a link in it leads to another screen
---

## What counts as "unsaved changes" in the settings dialog?
- Not an event but TWO questions. Browser autofill and password managers write into fields after the pane is painted and fire the same trusted (`isTrusted`) `input`/`change` events as keystrokes, so events cannot tell who typed. Listening to events alone made a pane "unsaved" while it was still opening, and category switch / closing asked questions nobody caused.
- Criterion, both must hold:
  1. the pane was touched (`touched`): a held control's change the operator owns (`sweep()`, `pgSettingsFill.owns()`), a control a card script hands to `pgSettingsAdopt()`, or a trusted key or input inside a code field's editor; AND
  2. `snapshot()` differs from the value the pane arrived with.
- Scrolling and clicking a card header do not pass (1); typing then undoing does not pass (2).
- `snapshot()` `serialize()`s the form (a code field keeps its textarea current); the comparison is delayed 120 ms (code fields can be large).

## Where is the baseline taken?
- Inside `paint()`, not one frame later: a fill landing in between would become the baseline and the next save would store it although nobody chose it.

## Why does a hand gesture ask for its own review?
- A card script writing into a field fires no event. Without the gesture's own review a generated key did not enable Save (it never did) and the next review put it back as if nobody had asked for it.

## How does a code field enable Save?
- A code field is a CodeMirror editor (`.pg-code-field`, `pg_code_editor_attach()`) over a hidden textarea the guard never holds. A trusted `keydown` or `beforeinput` inside it (`inCodeField()`) sets `touched`; a script that writes the textarea calls `pgSettingsAdopt([textarea])`, which marks any control of the pane's form and reviews.
- Symptom fixed in #13136: an edit of Additional robots.txt Content, the site-wide JSON-LD or llms.txt alone left Save disabled, and SEO's Block All Search Engines wrote its rule into a pane that could not be saved.

- A text area shut when the pane is painted (a folded row, a drawer) is not held either: a trusted `beforeinput` in one sets `touched`. Before, typing in it alone left Save disabled (#21978).

## What happens when a link in the dialog leads to another screen?
- With unsaved fields the panel's own window asks: "Leave the settings anyway?", "Keep Editing" / "Leave Without Saving" (`askAway()`). The link is pressed again after a yes, so the handlers that wait for its click still run. Before, the browser's own box asked, also for a lead to Connections whose fields are kept.
- Every link of the dialog counts, the ones under the list (Connections, System tools) too. `drops()` leaves out a settings address (it asks in `choose()`), a fragment of the same page, `mailto:` and the like, and a file; a click that opens another tab is not asked about.
- A lead to a service's page of Connections asks only when a changed field cannot be kept (`leavesBehind()`: a password, a key, a code field); see `connections-lead-keeps-pane.md`.
- A click right after typing counts: `look()` compares at once, without the 120 ms wait.
- Reload, Back and closing the tab still show the browser's own question (`pgSettingsModal.unsaved()`, `form-keeper.md`), silent for 5 s after a yes.

Tests: `tests/settings_lead_kept_test.php`.

Related: docs/memory/ui/settings-modal-autofill-restore.md
