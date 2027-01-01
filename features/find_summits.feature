Feature: Summits an activity reached
  The hub finds the summits the owner reached from the recorded track, so nobody has to write them down.

  Rules:
  - A summit is a named peak or pass of OpenStreetMap. It is reached when the track comes within 70
    meters of it, or within 100 meters at the height of the summit (10 meters more or less).
  - Every activity with a file is checked once, and again when a peak around it is added or moved.
  - Virtual activities and skiing on slopes do not count: the owner was not there, or a lift was. What was found before
    Garmin said that an activity was virtual goes.
  - A visit stays when the map loses the peak.

  Background:
    Given it is "2026-12-12 12:00" now
    And the map has the peak "Kettle Hill" of 437 meters at 47.5000, 19.0000
    And the map has the peak "Lantern Rock" at 47.5100, 19.0000
    And the peaks are refreshed

  Scenario: The summits in the order they were reached
    Given the hub has the "hiking" activity 101 recorded from 47.5150, 19.0000 to 47.4950, 19.0000
    When the summits are looked for
    Then activity 101 reached "Lantern Rock, Kettle Hill"

  Scenario: Passing by too far away is not reaching it
    Given the hub has the "hiking" activity 101 recorded from 47.5150, 19.0020 to 47.4950, 19.0020
    When the summits are looked for
    Then activity 101 reached no summit

  Scenario Outline: A little farther away the height decides
    Given the hub has the "cycling" activity 101 recorded from 47.4992, 18.9900 to 47.4992, 19.0100 at <height> meters
    When the summits are looked for
    Then "Kettle Hill" was reached <count> times

    Examples: 89 meters from Kettle Hill, which is 437 meters high
      | height | count |
      | 430    | 1     |
      | 380    | 0     |

  Scenario Outline: Sports that do not count
    Given the hub has the "<sport>" activity 101 recorded from 47.5150, 19.0000 to 47.4950, 19.0000
    When the summits are looked for
    Then activity 101 reached no summit

    Examples:
      | sport         |
      | virtual_ride  |
      | virtual_run   |
      | resort_skiing |

  Scenario: Garmin says later that an activity was virtual
    Given the hub has the "cycling" activity 101 recorded from 47.5150, 19.0000 to 47.4950, 19.0000
    And the summits were looked for
    And it is 31 days later
    And the map loses the peak "Lantern Rock"
    And the peaks are refreshed
    And Garmin has activity 101 "Game hills" started "2026-12-01 08:00"
    And Garmin lists activity 101 as a "virtual_ride" activity
    When the hub syncs with Garmin
    Then activity 101 reached no summit
    And "Kettle Hill" was reached 0 times
    When the summits are looked for
    Then 0 activities were checked

  Scenario: An activity is checked once
    Given the hub has the "hiking" activity 101 recorded from 47.5150, 19.0000 to 47.4950, 19.0000
    When the summits are looked for
    Then 1 activity was checked
    When the summits are looked for
    Then 0 activities were checked

  Scenario: A peak added to the map later is found in the history
    Given the hub has the "hiking" activity 101 recorded from 47.5150, 19.0000 to 47.4950, 19.0000
    And the summits were looked for
    When it is 31 days later
    And the map has the peak "Copper Knoll" at 47.4960, 19.0000
    And the peaks are refreshed
    And the summits are looked for
    Then activity 101 reached "Lantern Rock, Kettle Hill, Copper Knoll"

  Scenario: A visit stays when the map loses the peak
    Given the hub has the "hiking" activity 101 recorded from 47.5150, 19.0000 to 47.4950, 19.0000
    And the summits were looked for
    When it is 31 days later
    And the map loses the peak "Lantern Rock"
    And the map has the peak "Copper Knoll" at 47.4960, 19.0000
    And the peaks are refreshed
    And the summits are looked for
    Then activity 101 reached "Lantern Rock, Kettle Hill, Copper Knoll"

  Scenario: A summit reached by two activities
    Given the hub has the "hiking" activity 101 recorded from 47.5050, 19.0000 to 47.4950, 19.0000
    And the hub has the "road_biking" activity 102 recorded from 47.5050, 19.0000 to 47.4950, 19.0000
    When the summits are looked for
    Then "Kettle Hill" was reached 2 times

  Scenario: An activity whose file cannot be read has no summits and holds up nothing
    Given the hub has the "hiking" activity 101 with a broken file
    And the hub has the "hiking" activity 102 recorded from 47.5050, 19.0000 to 47.4950, 19.0000
    When the summits are looked for
    Then 2 activities were checked
    And activity 101 reached no summit
    And activity 102 reached "Kettle Hill"

  Scenario: Files that do not answer are tried again
    Given the hub has the "hiking" activity 101 whose file is missing
    When the summits are looked for
    Then 0 activities were checked
    And the check stopped early

  Scenario: An activity where no peaks are known
    Given the hub has the "hiking" activity 101 recorded from 10.0000, 20.0000 to 10.0100, 20.0000
    And the hub has the "hiking" activity 102 recorded from 47.6000, 19.1000 to 47.6100, 19.1000
    When the summits are looked for
    Then only activity 101 has no known peak around it
