Feature: Push names to Strava and Ride with GPS
  Names owed are sent right after a rename and every 15 minutes, to the copy Garmin uploaded there. Strava's copy is found by
  its start time; Ride with GPS's trip only by its link (match_copies.feature), and a new link owes
  the name anew. When the copy is not there (or not linked) yet, or the place fails, it is tried
  again later: after 15 minutes, then waiting twice as long each time, at most 6 hours. A copy still
  not there a day after the activity started was never uploaded there: that name is no longer owed
  to that place. A linked trip gone from Ride with GPS is forgotten, and its name no longer owed
  there. Garmin uploads every activity to Strava, and every one but virtual rides to Ride with GPS:
  a virtual ride's name is never owed there.

  Background:
    Given it is "2026-12-12 12:00" now
    And the hub has activity 101 "Budapest Cycling" started "2026-12-12 08:00"
    And activity 101 is linked to Ride with GPS trip "77"
    And the owner renamed activity 101 in the hub to "Coffee ride"

  Scenario: Both take the name
    When the names owed are sent
    Then Strava has activity 101 named "Coffee ride"
    And Ride with GPS has activity 101 named "Coffee ride"
    And activity 101's name is owed nowhere

  Scenario: Not on Strava yet: tried again later
    Given Strava does not have the activity yet
    When the names owed are sent
    Then Ride with GPS has activity 101 named "Coffee ride"
    And activity 101's name is still owed to Strava
    Given Strava has the activity now
    When it is 10 minutes later and the names owed are sent
    Then Strava has not been sent activity 101
    When it is 5 minutes later and the names owed are sent
    Then Strava has activity 101 named "Coffee ride"

  Scenario: A name changed again before it went out goes once, as the latest
    Given the owner renamed activity 101 in the hub to "Coffee and cake ride"
    When the names owed are sent
    Then Strava has activity 101 named "Coffee and cake ride"
    And activity 101's name is owed nowhere

  Scenario: Renamed again while the name was being sent: the latest name is still owed
    Given the owner renames activity 101 in the hub to "Coffee and cake ride" while Strava takes the name
    When the names owed are sent
    Then Strava has activity 101 named "Coffee ride"
    And activity 101's name is still owed to Strava
    When the names owed are sent
    Then Strava has activity 101 named "Coffee and cake ride"
    And activity 101's name is owed nowhere

  Scenario: Not connected to Strava yet: the name waits, and goes once Strava is connected
    Given the owner has not connected Strava
    When the names owed are sent
    Then Ride with GPS has activity 101 named "Coffee ride"
    And activity 101's name is still owed to Strava
    Given the owner connected Strava
    When it is 15 minutes later and the names owed are sent
    Then Strava has activity 101 named "Coffee ride"

  Scenario: Still not on Strava a day after the activity: no longer owed there
    Given Strava does not have the activity yet
    When the names owed are sent
    Then activity 101's name is still owed to Strava
    When it is 19 hours later and the names owed are sent
    Then activity 101's name is still owed to Strava
    When it is 1 hours later and the names owed are sent
    Then activity 101's name is owed nowhere
    And Strava has not been sent activity 101

  Scenario: An old activity renamed that is not on Strava: no longer owed there at once
    Given the hub has activity 102 "Budapest Walking" started "2025-05-01 08:00"
    And activity 102 is linked to Ride with GPS trip "78"
    And the owner renamed activity 102 in the hub to "Spring walk"
    And Strava does not have the activity yet
    When the names owed are sent
    Then Ride with GPS has activity 102 named "Spring walk"
    And activity 102's name is owed nowhere

  Scenario: Not linked to a Ride with GPS trip yet: the name waits, and the link brings it
    Given the hub has activity 103 "Lake loop" started "2026-12-12 10:00"
    And the owner renamed activity 103 in the hub to "Windy lake loop"
    When the names owed are sent
    Then Ride with GPS has not been sent activity 103
    And activity 103's name is owed to Ride with GPS only
    Given Ride with GPS has trip "79" departed "2026-12-12 10:03"
    When the trips are matched
    And it is 15 minutes later and the names owed are sent
    Then Ride with GPS has activity 103 named "Windy lake loop"
    And activity 103's name is owed nowhere

  Scenario: A linked trip gone from Ride with GPS is forgotten, and the name no longer owed there
    Given Ride with GPS no longer has trip "77"
    When the names owed are sent
    Then Ride with GPS has not been sent activity 101
    And activity 101 has no Ride with GPS id
    And activity 101's name is owed nowhere

  Scenario: A virtual ride's name is owed to Strava only
    Given the hub has the "virtual_ride" activity 102 "Virtual Ride" started "2026-12-12 09:00"
    And the owner renamed activity 102 in the hub to "Indoor hills"
    Then activity 102's name is owed to Strava only
    When the names owed are sent
    Then Strava has activity 102 named "Indoor hills"
    And Ride with GPS has not been sent activity 102
    And activity 102's name is owed nowhere

  Scenario: A virtual ride's name owed to Ride with GPS from before is dropped without asking
    Given the hub has the "virtual_ride" activity 102 "Virtual Ride" started "2026-12-12 09:00"
    And activity 102's name was owed to Strava and Ride with GPS
    When the names owed are sent
    Then Ride with GPS has not been sent activity 102
    And activity 102's name is owed nowhere
