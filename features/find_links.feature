Feature: Finding an activity's copies on Strava and Ride with GPS, for its links
  An activity the hub has no Strava or Ride with GPS id for is looked up there by its start time,
  without renaming anything, so its links show. A few a run, newest first; a lookup that found
  nothing is tried again after an hour for a recent activity (Garmin uploads with a delay) and
  after a week for an older one. An activity more than ten days old that is not found was never
  uploaded there: it is not looked up there again. Activities with a name owed to a target are left to the push,
  which finds the copy anyway. A virtual ride is never looked up on Ride with GPS: Garmin does not
  upload those there.

  Background:
    Given it is "2026-12-13 12:00" now

  Scenario: The copies are found and kept, and nothing is renamed
    Given the hub has activity 101 "Budapest Cycling" started "2026-12-12 08:00"
    And Strava's copy of activity 101 is "555" and Ride with GPS's is "77"
    When the links are looked up
    Then activity 101's Strava id is "555"
    And activity 101's Ride with GPS id is "77"
    And nothing was renamed on Strava or Ride with GPS
    When the links are looked up
    Then Strava was asked about activity 101 1 time

  Scenario: A recent activity not found yet is looked up again an hour later
    Given the hub has activity 101 "Budapest Cycling" started "2026-12-13 11:00"
    When the links are looked up
    Then activity 101 has no Strava id
    And Strava was asked about activity 101 1 time
    Given it is "2026-12-13 12:30" now
    When the links are looked up
    Then Strava was asked about activity 101 1 time
    Given it is "2026-12-13 13:01" now
    And Strava's copy of activity 101 is "556"
    When the links are looked up
    Then Strava was asked about activity 101 2 times
    And activity 101's Strava id is "556"

  Scenario: An activity a few days old not found is looked up once more a week later, then no more
    Given the hub has activity 101 "Budapest Cycling" started "2026-12-08 08:00"
    When the links are looked up
    Then Strava was asked about activity 101 1 time
    Given it is "2026-12-19 12:00" now
    When the links are looked up
    Then Strava was asked about activity 101 1 time
    Given it is "2026-12-20 12:01" now
    When the links are looked up
    Then Strava was asked about activity 101 2 times
    Given it is "2027-03-01 12:00" now
    When the links are looked up
    Then Strava was asked about activity 101 2 times

  Scenario: An old activity not found is not looked up there again
    Given the hub has activity 101 "Budapest Cycling" started "2025-06-01 08:00"
    When the links are looked up
    Then Strava was asked about activity 101 1 time
    Given it is "2027-03-01 12:00" now
    When the links are looked up
    Then Strava was asked about activity 101 1 time

  Scenario: An activity with a name owed is left to the push
    Given the hub has activity 101 "Budapest Cycling" started "2026-12-12 08:00"
    And the owner renamed activity 101 in the hub to "Coffee ride"
    When the links are looked up
    Then Strava was asked about activity 101 0 times
    And Ride with GPS was asked about activity 101 0 times

  Scenario: Newest first, and only a few a run
    Given the hub has activity 101 "Older" started "2026-12-10 08:00"
    And the hub has activity 102 "Newer" started "2026-12-11 08:00"
    When the links are looked up, 1 at most
    Then Strava was asked about activity 102 1 time
    And Strava was asked about activity 101 0 times

  Scenario: A target that is down or not connected is left for the next run
    Given the hub has activity 101 "Budapest Cycling" started "2026-12-12 08:00"
    And the hub has activity 102 "Lake loop" started "2026-12-11 08:00"
    And Strava is down
    And Ride with GPS is not connected
    When the links are looked up
    Then Strava was asked about activity 101 1 time
    And Strava was asked about activity 102 0 times
    And Ride with GPS was asked about activity 102 0 times
    And activity 101 has no Strava id

  Scenario: A virtual ride is not looked up on Ride with GPS
    Given the hub has the "virtual_ride" activity 101 "Virtual Ride" started "2026-12-12 08:00"
    When the links are looked up
    Then Strava was asked about activity 101 1 time
    And Ride with GPS was asked about activity 101 0 times
    Given it is "2027-03-01 12:00" now
    When the links are looked up
    Then Ride with GPS was asked about activity 101 0 times
