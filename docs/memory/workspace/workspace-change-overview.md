---
name: workspace-change-overview
description: The workspace-change-* files as a whole: which file answers which question about a proposed record change (who proposes, who reads the card, what names a record, moves, units, limits)
---

## What does this cluster cover?
- A record change that waits on a card: proposed by an assistant or an application, applied or set aside by a person, told in a decision, undone. The catalogue of kinds and their writers: `workspace-record-changes.md`.

## Which file answers what?
- What an application sends, the checks, the hourly limit, who applies: `workspace-change-proposals.md`.
- How its proposal is shown and which agent the API gives: `workspace-change-proposal-display.md`.
- Which name heads the cards and stands in the decision, a model assistant's too: `workspace-proposer-name.md`.
- Which person reads the values on a card: `workspace-change-readers.md`.
- With which scope an application is given a name: `workspace-change-scopes.md`.
- How a card, a decision and an undo call their record: `workspace-change-names.md`; what a channel is told of each field: `workspace-channel-told-changes.md`.
- Which label names a field, on the card and in an assistant's words: `workspace-change-field-labels.md`.
- A name that holds a "<": `workspace-change-card-names.md`.
- A field with no stored value, a late approval: `workspace-change-moves.md`.
- An amount with a decimal point: `workspace-change-money-decimal.md`. Weights and sizes: `workspace-change-measures.md`. Text limits against the columns: `workspace-change-text-limits.md`.
- A repeating calendar event moved to another day: `workspace-change-event-moved.md`.
- What a card warns of, and how the assistant is told it: `workspace-change-card-warning-told.md`.
- What a card takes from the question of the action's own screen: `other-cards-pressed-hunt.md`.
- What the person who applied it is told beside the change: `workspace-change-applied-said.md`; who reads each of its sentences: `workspace-change-said-by-right.md`.
- A submitted form marked complete: `workspace-change-form-complete.md`.
- An order cancelled or restored, a return refunded: what the card says before the press: `change-order-state-card.md`.

## Where is the code?
- `includes/workspace/changes.php` (kinds, check, write, card), `change_names.php` (people), `change_scopes.php` (applications), `proposals.php`, `api_proposals.php`, `bulk.php`.

## When is a file added here?
- A new rule of cards or decisions gets its own `workspace-change-<topic>.md` and one line in "Which file answers what?" above.
