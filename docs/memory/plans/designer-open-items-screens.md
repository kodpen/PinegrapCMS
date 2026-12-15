---
name: designer-open-items-screens
description: Plan designer-open-items, its screens in words: the State row for several elements, a background under a state, Balance lines, the Check for issues window, a component's options, the Assistant's two proposals
---

## How does the State row work for several elements? (DSO1)
- The panel of several elements gets the State row as its first row, as one element's has. Its states are those every selected element may have (Focus and Pressed only when each is a link, a button or a control).
- A row whose value differs between the elements shows "— Multiple —"; a change writes the state's rule on each element's own custom style class, giving the class to an element without one, all in one undo step.
- Not shown when one element is the page root, a text's inner element, inside a system widget or a shared component, as today.

## How is a background set under a state? (DSO2)
- Under Hover, Focus or Pressed the Custom Background Color row and the "Background layers" list are no longer dimmed. What they hold is written as the state's rule in User Styles; the Normal background stays in the element's `style` attribute as before.
- The rule carries `!important` where the Normal value is inline, or the state would never show. The canvas draws it through `#sd-state-view` as every state value.

## Where is "Balance lines"? (DSO3)
- In Typography, a switch under the line height row, for a heading and a text element: on writes `text-wrap: balance` to the element's own class, per screen size like its neighbours. A hint says browsers that do not know it keep the usual wrap.

## How is the "Check for issues" window put together? (DSO4, DSO5)
- Opened from the Studio's top bar beside Publish, and by "Check for issues" in the command list. A core modal at the large size: on the left the groups with their counts (Accessibility and HTML, Links, Search engines, Before publishing, Classes, Inline styles), on the right the chosen group's findings as rows: a severity mark, the sentence, the page and the element's name, "Show" (opens the page and selects the element).
- A group reads the check that already exists; none is run twice or reworded. "Check again" at the foot; the empty state says nothing was found.
- Classes: a class an element carries that no stylesheet of the design defines, with "Remove the class". Inline styles: an element whose `style` can become a class, with "Move into a class" (the element's own custom style class), one undo step each and "Move all".

## What are a component's options? (DSO6, DSO7)
- In a shared component's edit mode the right panel gets an "Options" section: a list of the options, "Add an option", each with a label, a kind (Switch, or Choices with their labels) and what it sets: an element inside chosen on the canvas, then a class or an attribute and its value for each choice.
- On a page, a selected use of the component shows those options in Content as a switch or a segmented control (a dropdown above four choices). The choice is kept on the use; the component's tree does not change.
- A use with no choice takes the option's first value. Deleting an option drops its choices from every use at the next save of that use.

## What do the Assistant's two tools propose? (DSO8)
- "Bind this list to …": the Assistant answers with a proposal card naming the collection, the fields it would bind to which element, and the filter and order read from the sentence; Apply binds, as the data binding panel would.
- "Move values to variables": a card listing each repeated colour, size or font with how many times it occurs and the variable it would become; each line has a checkbox; Apply writes the variables and replaces the values in one undo step.
