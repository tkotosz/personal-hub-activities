Feature: Counties around the towns
  The hub draws the counties the owner was in around the collected towns.

  Rules:
  - Only a county with a collected town is drawn.
  - The counties of a country are read again after 30 days. Some countries have none.
  - A list that is suddenly empty is taken for a broken answer: the counties stay.

  Background:
    Given it is "2026-12-12 12:00" now
    And the map has the town "Riverton" from 47.50 to 47.60
    And the map has the county "Eastshire" from 47.00 to 48.00
    And the map has the county "Northshire" from 48.00 to 49.00
    And the towns are refreshed

  Scenario: Only the county with a collected town
    Given the counties are refreshed
    Then no county is drawn
    When the hub has the "cycling" activity 101 recorded from 47.5500, 19.0500 to 47.5600, 19.0500
    And the towns gone through are looked for
    Then the county "Eastshire" is drawn

  Scenario: Read again after 30 days
    Given the counties are refreshed
    And the counties are refreshed
    Then the map was asked for the counties of "HU, AT"
    When it is 31 days later
    And the counties are refreshed
    Then the map was asked for the counties of "HU, AT, HU, AT"

  Scenario: The map is busy
    Given the map has no time for counties
    When the counties are refreshed
    Then the counties are worth another try soon

  Scenario: An empty list changes nothing
    Given the counties are refreshed
    When it is 31 days later
    And the map loses its counties
    And the counties are refreshed
    Then the hub knows 2 counties
