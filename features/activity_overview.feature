Feature: All activities at once
  The admin app loads every activity once, with its route, and lists, filters and draws them on the
  device: a changed filter answers without asking the hub again.

  Rules:
  - Every activity is there, newest first, however many there are.
  - The routes are most of the data, so they are given only when they are asked for,
    for all activities or for one.
  - An activity whose file was not read yet has no route yet. Without positions the route is empty.
  - When it was over is given with its pauses; not before its file was read.

  Scenario: Every activity, newest first
    Given the hub has these activities:
      | garmin id | sport   | started          | km | hours | climb |
      | 1         | cycling | 2025-12-30 08:00 | 40 | 2     | 300   |
      | 3         | running | 2026-01-04 08:00 | 10 | 1     | 50    |
      | 2         | cycling | 2026-01-03 08:00 | 60 | 3     | 500   |
    When the owner asks for all activities at once
    Then all of these are given:
      | name       | sport   | started          | km | hours | climb |
      | Activity 3 | running | 2026-01-04 08:00 | 10 | 1     | 50    |
      | Activity 2 | cycling | 2026-01-03 08:00 | 60 | 3     | 500   |
      | Activity 1 | cycling | 2025-12-30 08:00 | 40 | 2     | 300   |

  Scenario: Where an activity went
    Given the hub has activity 101 recorded through "10.000,20.000; 10.001,20.000; 10.001,20.001"
    And the starts and ends are looked for
    When the owner asks for all activities at once, with their routes
    Then "Activity 101" is given from "10.000,20.000" to "10.001,20.001"
    And "Activity 101" is given with the route "10.000,20.000; 10.001,20.000; 10.001,20.001"

  Scenario: When an activity was over
    Given the hub has activity 101 recorded through "10.000,20.000; 10.001,20.000", paused, and ended at "2026-12-12 18:00"
    And the starts and ends are looked for
    And the hub has activity 102 recorded through "10.000,20.000; 10.001,20.000"
    When the owner asks for all activities at once
    Then "Activity 101" is given as over at "2026-12-12 18:00"
    And "Activity 102" is given without the time it was over

  Scenario: The route of one activity
    Given the hub has activity 101 recorded through "10.000,20.000; 10.001,20.000; 10.001,20.001"
    And the hub has activity 102 recorded through "11.000,21.000; 11.001,21.000"
    And the starts and ends are looked for
    When the owner asks for the route of activity 101
    Then its route is "10.000,20.000; 10.001,20.000; 10.001,20.001"

  Scenario: The routes are left out unless they are asked for
    Given the hub has activity 101 recorded through "10.000,20.000; 10.001,20.000"
    And the starts and ends are looked for
    When the owner asks for all activities at once
    Then "Activity 101" is given from "10.000,20.000" to "10.001,20.000"
    And "Activity 101" is given without a route

  Scenario: Not read yet, or without positions
    Given the hub has activity 101 recorded through "none; none"
    And the starts and ends are looked for
    And the hub has activity 102 recorded through "10.000,20.000; 10.001,20.000"
    When the owner asks for all activities at once, with their routes
    Then "Activity 101" is given with an empty route
    And "Activity 102" is given without a route
