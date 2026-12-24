Feature: The towns of the map
  The hub keeps the towns and villages of the countries the owner goes to, with their official
  borders, as OpenStreetMap has them.

  Rules:
  - A town is a place with a local government of its own; a part of a town belongs to the town.
  - Countries are read whole, so where the owner was is never told to anyone (here Hungary and Austria).
  - A country is read again after 30 days.
  - A list that breaks off, or is less than half as long as the last one, is not kept.

  Background:
    Given it is "2026-12-12 12:00" now
    And the map has the town "Riverton" from 47.50 to 47.60
    And the map has the town "Lakeside" from 47.60 to 47.70
    And the map has the Austrian town "Cedar Falls" from 48.00 to 48.10

  Scenario: Every country is read once
    When the towns are refreshed
    Then the map was asked for the towns of "HU, AT"
    And the hub knows 2 towns of "HU" and 1 of "AT"

  Scenario: A country is read again after 30 days
    Given the towns are refreshed
    When it is 29 days later
    And the towns are refreshed
    Then the map was asked for the towns of "HU, AT"
    When it is 2 days later
    And the towns are refreshed
    Then the map was asked for the towns of "HU, AT, HU, AT"

  Scenario: A busy map is asked again soon
    Given the map has no time for towns
    When the towns are refreshed
    Then the map was asked for the towns of "HU"
    And the towns are worth another try soon

  Scenario: A list that breaks off is not kept
    Given the towns are refreshed
    When it is 31 days later
    And the map has the town "Birch Hollow" from 47.70 to 47.80
    And the map's list of towns breaks off
    And the towns are refreshed
    Then the refresh of the towns stopped early
    And the hub knows 2 towns of "HU" and 1 of "AT"

  Scenario: A list much shorter than the last one is not kept
    Given the map has the town "Birch Hollow" from 47.70 to 47.80
    And the towns are refreshed
    When it is 31 days later
    And the map loses the town "Riverton"
    And the map loses the town "Birch Hollow"
    And the towns are refreshed
    Then the refresh of the towns stopped early
    And the hub knows 3 towns of "HU" and 1 of "AT"
