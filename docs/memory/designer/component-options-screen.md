---
name: component-options-screen
description: A shared component's options on screen (#15698): the "Options" rows of the "Shared Component" section, the option's form, choosing its element on the canvas, and a place's rows under "This place"
module: component_overrides
---

## Where are a component's options edited?
- A selected place of the component (not at content level): the "Shared Component" section has "Options" after "Variants" (`_sdCoOptsHtml()`; the part `compoptions` fills it, `fillOptions()`). The model is in `component-options-model.md`.
- A row per stored option: an icon (switch or list), its label ("Untitled option" when empty), its kind and element (`getNodeLabel()`), a three-dot menu (Edit, Delete). An option that draws nothing yet has an amber line saying why: "Choose an element on the canvas.", an attribute it may not set, or fewer than two values.
- "Add an option" (at most twelve; gone at twelve) adds a switch setting a class, labelled "Option n", and opens its form with the focus in Label. A click on a row, or Enter, opens or closes its form; Delete or Backspace on a row deletes it.

## What does the form hold?
- Label; Kind (Switch, List of choices); Element: its name and "Choose on the canvas"; Sets (A class, An attribute) and, for an attribute, its name, checked by `optionAttrOk()` with a rose line naming the allowed ones; Values: a switch's Off and On, a list's label and value per choice with "Add a choice" (up to twelve) and a remove button above two; "Done" and "Delete the option".
- A field is written when it changes (Enter or leaving it); Escape gives it back what it held. Each write is one undo step on the component (`_sdCoWrite()`), saved with the component by Save.
- Kind changes keep the values: a switch keeps the first two, named Off and On; a list keeps at least two, named "Choice n" (`choicesFor()`).

## How is the element chosen on the canvas?
- "Choose on the canvas" turns the row into "Click an element of the component on the canvas." with Cancel. The next click on an element inside the selected place becomes the option's element; the click is taken in the capture phase, so the selection does not move. Escape or Cancel leaves it as it was.

## What does Delete do?
- The option leaves the list with a Result line ("… was deleted. Places that chose a value for it drop it at their next save.") and Undo, which takes the keyboard. A place's stored choice for it is dropped when that place next picks a value (`placeChoicesWith()` runs `choicesKept()`); drawing ignores it meanwhile.

## What does a place show?
- A component with an option counts as having per-place choices (`_sdCoHasSid()`): its places get "This place" and its elements are read-only there until "Edit the component".
- Under "This place", after the "Variant" row, one row per complete option (`placeOptionRows()` in the part `overrides`): a switch; a segmented control (`.sd-seg-grp`) up to four choices; a list above four. A value other than the first carries the changed dot and counts in the section head; its reset returns to the first value. Not at content level: a content editor's save keeps only `_place`.
- A pick is one undo step on the page (`placeChoose()`); the place keeps only choices that differ from the first value, and none leaves no `_choices`.

## Which files?
- `assets/js/style_designer_compoptions.js` (part `compoptions`, `includes/designer_parts/compoptions.php`, the first part with its own stylesheet, `assets/css/style_designer_compoptions.css`). The core loads the part `overrides` first, which brings the model.

## Tests?
- `tests/component_options_screen_test.php`: the part described, the list and form, twelve at most and Delete, a place's rows and picks, the core's wiring.
