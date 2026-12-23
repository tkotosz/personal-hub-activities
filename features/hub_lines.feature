Feature: The hub's own lines on Strava
  The hub adds a line of its own below the description on Strava: the weather the activity had. It
  takes the place of the apps that did so before.

  Rules:
  - The hub's description stays the owner's text. The lines are only added when it is sent, and only
    to Strava.
  - Only activities that started from a set day on get lines (here "2027-01-01"). What stands on
    Strava below an older one is another app's, and is left alone.
  - A name never waits for the lines: they follow with the next names that are sent.
  - A Strava export has the hub's lines in its descriptions: an import leaves them out.

  Background:
    Given it is "2027-01-02 12:00" now
    And the hub has activity 101 "Riverton Cycling" started "2027-01-02 08:00"

  Scenario: Below the owner's text
    Given the owner renamed activity 101 in the hub to "Coffee ride" with the description "With Alex."
    And activity 101 had 7 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      With Alex.

      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """
    And activity 101's description is "With Alex."
    And activity 101's name is owed to Ride with GPS only

  Scenario: Without a text of the owner
    Given activity 101 had 7 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: The temperature changed a lot
    Given activity 101 had from 4 °C to 11 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🌡️ 4–11 °C (feels like 5 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: Around freezing
    Given activity 101 had from -3 °C to 2 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🌡️ -3 to 2 °C (feels like -4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: The weather comes later than the name
    Given the owner renamed activity 101 in the hub to "Coffee ride"
    When the names owed are sent
    Then Strava has activity 101 named "Coffee ride"
    And Strava's description of activity 101 was left alone
    When activity 101 had 7 °C
    And it is 15 minutes later and the names owed are sent
    Then Strava has activity 101 described as:
      """
      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: Lines already on Strava are not sent again
    Given activity 101 had 7 °C
    And the names owed are sent
    When it is 15 minutes later and the names owed are sent
    Then Strava was sent activity 101 once

  Scenario: A line that goes away is taken off Strava, also when nothing is left
    Given activity 101 had 7 °C
    And the names owed are sent
    When activity 101's weather turns out to be unknown
    And it is 15 minutes later and the names owed are sent
    Then Strava has an empty description for activity 101

  Scenario: An activity from before the lines began keeps what it has
    Given the hub has activity 102 "Lakeside Cycling" started "2026-12-31 08:00"
    And activity 102 had 7 °C
    When the names owed are sent
    Then Strava has not been sent activity 102
    Given the owner renamed activity 102 in the hub to "Last ride of the year"
    When the names owed are sent
    Then Strava has activity 102 named "Last ride of the year"
    And Strava's description of activity 102 was left alone

  Scenario: Ride with GPS gets the owner's text only
    Given activity 101 is linked to Ride with GPS trip "77"
    And the owner renamed activity 101 in the hub to "Coffee ride" with the description "With Alex."
    And activity 101 had 7 °C
    When the names owed are sent
    Then Ride with GPS has activity 101 described as "With Alex."

  Scenario: An activity that never reached Strava is given up on once
    Given activity 101 had 7 °C
    And Strava does not have the activity yet
    When it is 24 hours later and the names owed are sent
    Then activity 101's name is owed nowhere
    When it is 1 hours later and the names owed are sent
    Then activity 101's name is owed nowhere

  Scenario: The lines do not shorten the wait after a failure
    Given the owner renamed activity 101 in the hub to "Coffee ride"
    And Strava does not have the activity yet
    And the names owed are sent
    And activity 101 had 7 °C
    And Strava has the activity now
    When it is 10 minutes later and the names owed are sent
    Then Strava has not been sent activity 101
    When it is 5 minutes later and the names owed are sent
    Then Strava has activity 101 named "Coffee ride"

  Scenario: A change long after the activity is not sent
    Given it is "2027-02-10 12:00" now
    And activity 101 had 7 °C
    When the names owed are sent
    Then Strava has not been sent activity 101

  Scenario: An import of a Strava export leaves the hub's lines out
    Given the Strava export "activities/export.zip" has "Coffee ride" started "2027-01-02 08:00" described as:
      """
      With Alex.

      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """
    When the owner imports the Strava export "activities/export.zip"
    Then activity 101 is named "Coffee ride"
    And activity 101's description is "With Alex."
