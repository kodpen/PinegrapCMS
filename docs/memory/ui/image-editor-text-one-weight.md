---
name: image-editor-text-one-weight
description: Which weight a text layer of the Artifact Canvas is drawn in when its font has no bold face (Poster, a Google font with one weight): never a bold the browser makes up (#21768)
module: image_editor
---

## In which weight is a text drawn when its font has no bold?
- In the heaviest weight the font has. A browser thickens a face by itself when a bold is asked and the family has none; the letters of Impact then run into one another (#21768).
- The layer keeps the weight that was chosen; only the drawing asks the font what it has.
