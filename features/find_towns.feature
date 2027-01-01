Feature: Towns an activity reached
  The hub collects the towns and villages the owner was in, from the recorded track.

  Rules:
  - A town is collected when the track comes within a kilometer of its center, inside its official
    border. In these towns the center is in the middle.
  - A town whose border was only crossed is passed: known, but still to visit.
  - Every activity with a file is checked once, and again when a town around it is added, or its
    border or center changes.
  - Nothing is checked before the towns of every country are known.
  - Virtual activities and skiing on slopes do not count. What was found before Garmin said that an activity was virtual
    goes.
  - A visit stays when the map loses the town.

  Background:
    Given it is "2026-12-12 12:00" now
    And the map has the town "Riverton" from 47.50 to 47.60
    And the map has the town "Lakeside" from 47.60 to 47.70
    And the map has the Austrian town "Cedar Falls" from 48.00 to 48.10

  Scenario: The towns in the order they were entered
    Given the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    When the towns gone through are looked for
    Then activity 101 went through "Lakeside, Riverton"

  Scenario: Crossing only the outskirts is not being there
    Given the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.6500, 19.0700 to 47.5500, 19.0700
    When the towns gone through are looked for
    Then activity 101 went through no town
    And "Lakeside, Riverton" are still to visit

  Scenario: A town passed before and reached now is collected
    Given the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.5700, 19.0500 to 47.5800, 19.0500
    And the hub has the "cycling" activity 102 recorded from 47.5700, 19.0500 to 47.5500, 19.0500
    When the towns gone through are looked for
    Then the owner was in "Riverton" 1 times
    And no town is still to visit

  Scenario: Passing by outside the border is not being there
    Given the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.6500, 18.9990 to 47.5500, 18.9990
    When the towns gone through are looked for
    Then activity 101 went through no town

  Scenario Outline: Sports that do not count
    Given the towns are refreshed
    And the hub has the "<sport>" activity 101 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    When the towns gone through are looked for
    Then activity 101 went through no town

    Examples:
      | sport         |
      | virtual_ride  |
      | virtual_run   |
      | resort_skiing |

  Scenario: Garmin says later that an activity was virtual
    Given the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    And the towns gone through were looked for
    And Garmin has activity 101 "Game hills" started "2026-12-01 08:00"
    And Garmin lists activity 101 as a "virtual_ride" activity
    When the hub syncs with Garmin
    Then activity 101 went through no town
    And the owner was in "Riverton" 0 times
    When the towns gone through are looked for
    Then the towns of 0 activities were looked for

  Scenario: An activity is checked once
    Given the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    When the towns gone through are looked for
    Then the towns of 1 activity were looked for
    When the towns gone through are looked for
    Then the towns of 0 activities were looked for

  Scenario: Nothing is checked before every country is known
    Given the hub has the "cycling" activity 101 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    When the towns gone through are looked for
    Then the towns of 0 activities were looked for
    When the towns are refreshed
    And the towns gone through are looked for
    Then activity 101 went through "Lakeside, Riverton"

  Scenario: A town whose border grew is found in the history
    Given the map has the town "Birch Hollow" from 47.80 to 47.90
    And the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.7950, 19.0500 to 47.6500, 19.0500
    And the towns gone through were looked for
    When it is 31 days later
    And the map has the town "Birch Hollow" from 47.70 to 47.90
    And the towns are refreshed
    And the towns gone through are looked for
    Then activity 101 went through "Birch Hollow, Lakeside"

  Scenario: A visit stays when the map loses the town
    Given the towns are refreshed
    And the hub has the "cycling" activity 101 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    And the towns gone through were looked for
    When it is 31 days later
    And the map loses the town "Lakeside"
    And the map has the town "Birch Hollow" from 47.60 to 47.62
    And the towns are refreshed
    And the towns gone through are looked for
    Then activity 101 went through "Lakeside, Birch Hollow, Riverton"

  Scenario: A town two activities went through
    Given the towns are refreshed
    And the hub has the "hiking" activity 101 recorded from 47.5500, 19.0500 to 47.5600, 19.0500
    And the hub has the "cycling" activity 102 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    When the towns gone through are looked for
    Then the owner was in "Riverton" 2 times

  Scenario: An activity whose file cannot be read has no towns and holds up nothing
    Given the towns are refreshed
    And the hub has the "hiking" activity 101 with a broken file
    And the hub has the "cycling" activity 102 recorded from 47.6500, 19.0500 to 47.5500, 19.0500
    When the towns gone through are looked for
    Then the towns of 2 activities were looked for
    And activity 101 went through no town
    And activity 102 went through "Lakeside, Riverton"

  Scenario: Files that do not answer are tried again
    Given the towns are refreshed
    And the hub has the "hiking" activity 101 whose file is missing
    When the towns gone through are looked for
    Then the towns of 0 activities were looked for
    And the search for towns stopped early
