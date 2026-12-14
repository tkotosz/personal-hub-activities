Feature: Links to an activity on Garmin Connect, Strava and Ride with GPS
  The hub keeps an activity's ids elsewhere, so it can link to it there and rename it without a
  search: Garmin's from the sync, Strava's from the owner's Strava export and from the copy found
  when a name is sent, Ride with GPS's from matching its trip list. A Strava id is a reference to the
  owner's activity there, not data from it.

  Background:
    Given it is "2026-12-12 12:00" now

  Scenario: Strava's id from the owner's export
    Given the hub has activity 101 "Budapest Cycling" started "2023-11-20 06:42"
    And the Strava export "uploads/export.zip" has "Morning loop" started "2023-11-20 06:43"
    When the owner imports the Strava export "uploads/export.zip"
    Then activity 101's Strava id is "1"
    And activity 101 has no Ride with GPS id

  Scenario: Sending a name keeps the copies' ids, and the next name goes straight to them
    Given the hub has activity 101 "Budapest Cycling" started "2026-12-12 08:00"
    And Strava's copy of activity 101 is "555" and Ride with GPS's is "77"
    And the owner renamed activity 101 in the hub to "Coffee ride"
    When the trips are matched
    And the names owed are sent
    Then activity 101's Strava id is "555"
    And activity 101's Ride with GPS id is "77"
    Given the owner renamed activity 101 in the hub to "Coffee and cake ride"
    When the names owed are sent
    Then Strava was sent activity 101 with its id "555"
    And Ride with GPS was sent activity 101 with its id "77"

  Scenario: The ids from an export imported before the hub kept them
    Given the hub has activity 101 "Budapest Cycling" started "2023-11-20 06:42"
    And the Strava export "uploads/export.zip" has "Morning loop" started "2023-11-20 06:43"
    And the Strava export "uploads/export.zip" has "Somewhere else" started "2023-12-01 10:00"
    When the Strava ids are taken from "uploads/export.zip"
    Then activity 101's Strava id is "1"
    And activity 101 is named "Budapest Cycling"
    And the backfill remembered 1, knew 0 already, and found no activity for 1 line
    When the Strava ids are taken from "uploads/export.zip"
    Then the backfill remembered 0, knew 1 already, and found no activity for 1 line
