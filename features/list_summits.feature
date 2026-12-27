Feature: The peaks of a country, reached and still to reach
  The owner sees which peaks of a country are left.

  Rules:
  - Every named peak of the country counts, small hills too; passes do not.
  - A peak on a border counts in both countries.
  - The map has some summits twice, close together under the same name. When one of the two was
    reached, the other is left out: it is not another summit to reach.

  Background:
    Given it is "2026-12-12 12:00" now
    And the map has the peak "Kettle Hill" at 47.5000, 19.0000
    And the hub has the "hiking" activity 101 recorded from 47.5050, 19.0000 to 47.4950, 19.0000

  Scenario: What was reached and what is left
    Given the map has the peak "Lantern Rock" at 47.6000, 19.0000
    And the map has the Austrian peak "Copper Knoll" at 47.2000, 13.0000
    And the peaks are refreshed
    When the summits are looked for
    Then in "HU" the peaks "Kettle Hill" are reached and "Lantern Rock" are left

  Scenario: A peak on the border is in both countries
    Given the map has the peak "Lantern Rock" at 47.6000, 19.0000
    And the map has the Austrian peak "Kettle Hill" at 47.5000, 19.0000
    And the map has the Austrian peak "Copper Knoll" at 47.2000, 13.0000
    And the peaks are refreshed
    When the summits are looked for
    Then in "HU" the peaks "Kettle Hill" are reached and "Lantern Rock" are left
    And in "AT" the peaks "Kettle Hill" are reached and "Copper Knoll" are left

  Scenario: The second entry of a reached summit is not left to reach
    Given the map has the peak "Kettle Hill / Teakogel" at 47.5000, 19.0030
    And the map has the peak "Lantern Rock" at 47.5000, 19.0031
    And the peaks are refreshed
    When the summits are looked for
    Then in "HU" the peaks "Kettle Hill" are reached and "Lantern Rock" are left

  Scenario: Another summit of the same name farther away is left to reach
    Given the map has the peak "Kettle Hill Junior" at 47.5000, 19.0100
    And the peaks are refreshed
    When the summits are looked for
    Then in "HU" the peaks "Kettle Hill" are reached and "Kettle Hill Junior" are left
