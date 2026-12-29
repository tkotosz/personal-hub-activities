Feature: Send an activity's name again
  A name changed on Strava or Ride with GPS after the hub sent its own is not seen by the hub. The
  owner can have the hub's name sent again: it is owed to every place that takes the activity, also
  when nothing was owed any more. The activity itself does not change, so nothing is announced.

  Background:
    Given it is "2026-12-12 12:00" now
    And the hub has activity 101 "Coffee ride" started "2026-12-12 08:00"
    And activity 101 is linked to Ride with GPS trip "77"

  Scenario: Both have the hub's name again
    When the owner has the name of activity 101 sent again
    Then activity 101's name is owed to Strava and Ride with GPS
    When the names owed are sent
    Then Strava has activity 101 named "Coffee ride"
    And Ride with GPS has activity 101 named "Coffee ride"
    And activity 101's name is owed nowhere

  Scenario: A name waiting after a failure is sent at once
    Given the owner renamed activity 101 in the hub to "Espresso ride"
    And the owner has not connected Strava
    And the names owed are sent
    And the owner connected Strava
    When the owner has the name of activity 101 sent again
    And the names owed are sent
    Then Strava has activity 101 named "Espresso ride"

  Scenario: A virtual ride's name goes to Strava only
    Given the hub has the "virtual_ride" activity 102 "Indoor hills" started "2026-12-12 09:00"
    When the owner has the name of activity 102 sent again
    Then activity 102's name is owed to Strava only

  Scenario: There is no such activity
    When the owner has the name of an unknown activity sent again
    Then it is refused: there is no such activity
