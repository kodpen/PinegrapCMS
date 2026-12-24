---
name: email-campaign-to-those-who-got-one
description: New Campaign's "People who got a campaign" choice and Edit Campaign's "Send a correction": who counts as having got it, who is left out and why, one mail a person
---

## How is a correction sent to exactly the people who got a campaign?
- New Campaign, Recipients card: beside the contact groups a campaign that already reached somebody is chosen, and the people it reached become recipients. Edit Campaign of such a campaign has "Send a correction", which opens New Campaign with the choice filled in.
- Why: a campaign with a wrong offer code stopped at "3 of 6" had no way to write to those three; a contact group reaches all six again (#19130).

## Who counts as having got it?
- The `email_recipients` rows the mail really went out for: `complete = 1` and not `failed`, less the addresses whose mail for that campaign bounced. Edit Campaign's "3 of 6" counts failed rows as done, so the number offered here can be lower.
