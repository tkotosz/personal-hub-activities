Feature: Where an activity started and ended
  The hub knows where each activity started and ended, so the owner finds the ones from a place.

  Rules:
  - The start is the first recorded place, the end is the last one.
  - Each activity's file is read once for this, newest first.
  - An activity without positions has neither, nor has one whose file cannot be read.

  Scenario: The first and the last recorded place
    Given the hub has activity 101 recorded through "10.0,20.0; 10.1,20.1; 10.2,20.3"
    When the starts and ends are looked for
    Then activity 101 started at "10.0,20.0" and ended at "10.2,20.3"
    And no start or end is left to look for

  Scenario: A place is recorded only some time after the start
    Given the hub has activity 101 recorded through "none; 10.1,20.1; 10.2,20.3; none"
    When the starts and ends are looked for
    Then activity 101 started at "10.1,20.1" and ended at "10.2,20.3"

  Scenario: An activity indoors has none, and is not looked at again
    Given the hub has activity 101 recorded through "none; none"
    When the starts and ends are looked for
    Then activity 101 has no start and end
    And no start or end is left to look for

  Scenario: A file that cannot be read holds up nothing
    Given the hub has activity 102 with a broken file
    And the hub has activity 101 recorded through "10.0,20.0; 10.2,20.3"
    When the starts and ends are looked for
    Then activity 102 has no start and end
    And activity 101 started at "10.0,20.0" and ended at "10.2,20.3"
