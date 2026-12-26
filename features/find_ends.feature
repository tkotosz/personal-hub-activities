Feature: Where an activity started and ended, and its route
  The hub knows where each activity started and ended, so the owner finds the ones from a place, and
  its route, so that all of them can be drawn on one map.

  Rules:
  - The start is the first recorded place, the end is the last one.
  - The route has only the corners that matter: no recorded place is more than 10 meters from it.
  - The route is cut at a pause in the recording: the owner may have gone any way there.
  - Each activity's file is read once for this, newest first.
  - An activity without positions has none of them, nor has one whose file cannot be read.
  - Every sport counts, virtual rides too: whoever draws the routes decides which to show.

  Scenario: The first and the last recorded place
    Given the hub has activity 101 recorded through "10.000,20.000; 10.100,20.100; 10.200,20.300"
    When the starts and ends are looked for
    Then activity 101 started at "10.000,20.000" and ended at "10.200,20.300"
    And no start or end is left to look for

  Scenario: A place is recorded only some time after the start
    Given the hub has activity 101 recorded through "none; 10.100,20.100; 10.200,20.300; none"
    When the starts and ends are looked for
    Then activity 101 started at "10.100,20.100" and ended at "10.200,20.300"

  Scenario: An activity indoors has none, and is not looked at again
    Given the hub has activity 101 recorded through "none; none"
    When the starts and ends are looked for
    Then activity 101 has no start and end
    And activity 101 has an empty route
    And no start or end is left to look for

  Scenario: A file that cannot be read holds up nothing
    Given the hub has activity 102 with a broken file
    And the hub has activity 101 recorded through "10.000,20.000; 10.200,20.300"
    When the starts and ends are looked for
    Then activity 102 has no start and end
    And activity 102 has an empty route
    And activity 101 started at "10.000,20.000" and ended at "10.200,20.300"

  Scenario: The route has only the corners
    Given the hub has activity 101 recorded through "10.000,20.000; 10.001,20.000; 10.002,20.000; 10.002,20.001"
    When the starts and ends are looked for
    Then activity 101 has the route "10.000,20.000; 10.002,20.000; 10.002,20.001"

  Scenario: A pause cuts the route
    Given the hub has activity 101 recorded through "10.000,20.000; 10.001,20.000; none; none; 10.005,20.000; 10.006,20.000"
    When the starts and ends are looked for
    Then activity 101 has the route "10.000,20.000; 10.001,20.000 | 10.005,20.000; 10.006,20.000"

  Scenario: A virtual ride has a route too
    Given the hub has the "virtual_ride" activity 101 recorded through "10.000,20.000; 10.001,20.000"
    When the starts and ends are looked for
    Then activity 101 has the route "10.000,20.000; 10.001,20.000"

  Scenario: An activity from before the routes were kept is read again
    Given the hub has activity 101 recorded through "10.000,20.000; 10.001,20.000"
    And activity 101 was read before the routes were kept
    Then activity 101 started at "10.000,20.000" and ended at "10.001,20.000"
    And activity 101 has no route yet
    When the starts and ends are looked for
    Then activity 101 has the route "10.000,20.000; 10.001,20.000"
    And activity 101 started at "10.000,20.000" and ended at "10.001,20.000"
    And no start or end is left to look for
