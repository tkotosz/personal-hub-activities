Feature: Rename an activity
  The owner names (and describes) an activity in the hub: in the admin app or through Claude. The
  name is kept the same on Strava and Ride with GPS: every change is owed to both. A name is 1 to
  255 characters; a description may be empty.

  Background:
    Given it is "2026-12-12 12:00" now
    And the hub has activity 101 "Budapest Cycling" started "2026-12-10 08:00"

  Scenario: Renaming
    When the owner renames activity 101 to "Coffee ride" with the description "Flat white at the end"
    Then activity 101 is named "Coffee ride"
    And activity 101's description is "Flat white at the end"
    And activity 101's name is owed to Strava and Ride with GPS
    And the hub announced "activities.activity.renamed"

  Scenario: Renaming without a description keeps the description
    Given the owner renamed activity 101 in the hub to "Coffee ride" with the description "Flat white"
    When the owner renames activity 101 to "Espresso ride"
    Then activity 101's description is "Flat white"

  Scenario: Renaming to the same name changes nothing
    When the owner renames activity 101 to "Budapest Cycling"
    Then activity 101's name is owed nowhere

  Scenario: A name cannot be empty
    When the owner renames activity 101 to "   "
    Then the rename is refused: "The name is empty."
    And activity 101 is named "Budapest Cycling"

  Scenario: An activity that does not exist
    When the owner renames activity 999 to "Ghost ride"
    Then the rename is refused: there is no such activity
