Feature: Sync activities from Garmin
  Every activity the owner records reaches the hub by itself: Garmin is read every hour, each new
  activity is kept with its original file in the shared activities folder, and a name or
  description changed in Garmin Connect becomes the hub's. Names are read again for the last 14
  days only; climbing corrected there is taken at any age, and so is that an activity was virtual. Garmin lists no description when there is none: one that was there before and is
  gone was cleared by the owner, so the hub's is cleared and the empty description goes to Strava
  and Ride with GPS too; an empty one that was never written leaves theirs alone.

  The latest change wins: a rename in the hub stays until Garmin's name changes again. Every change
  of a name is owed to Strava and Ride with GPS; a new activity's name too when it is from the last
  two days (older ones are history and keep the names they have there).

  Background:
    Given it is "2026-12-12 12:00" now

  Scenario: A new activity is kept with its file
    Given Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    When the hub syncs with Garmin
    Then the hub has 1 activity
    And activity 101 is named "Budapest Cycling"
    And activity 101's original file is kept in the activities folder
    And the hub announced "activities.activity.imported"

  Scenario: Syncing again adds nothing
    Given Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    And the hub has synced with Garmin
    When the hub syncs with Garmin
    Then the hub has 1 activity
    And Garmin was asked for 1 file

  Scenario: A rename in Garmin Connect becomes the hub's
    Given Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    And the hub has synced with Garmin
    And the owner renamed activity 101 in Garmin Connect to "Coffee ride"
    When the hub syncs with Garmin
    Then activity 101 is named "Coffee ride"
    And activity 101's name is owed to Strava and Ride with GPS

  Scenario: A rename in the hub stays until Garmin's name changes again
    Given Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    And the hub has synced with Garmin
    And the owner renamed activity 101 in the hub to "Hill repeats"
    When the hub syncs with Garmin
    Then activity 101 is named "Hill repeats"
    When the owner renamed activity 101 in Garmin Connect to "Hills"
    And the hub syncs with Garmin
    Then activity 101 is named "Hills"

  Scenario: A description written in Garmin Connect becomes the hub's
    Given Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    And the hub has synced with Garmin
    And the owner wrote the description "Windy" for activity 101 in Garmin Connect
    When the hub syncs with Garmin
    Then activity 101's description is "Windy"
    And activity 101's name is owed to Strava and Ride with GPS

  Scenario: A description cleared in Garmin Connect is cleared in the hub and goes out empty
    Given Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    And the owner wrote the description "Windy" for activity 101 in Garmin Connect
    And the hub has synced with Garmin
    And the owner cleared the description of activity 101 in Garmin Connect
    When the hub syncs with Garmin
    Then activity 101's description is ""
    And activity 101's name is owed to Strava and Ride with GPS
    And activity 101's empty description is sent with its name

  Scenario: An activity that never had a description keeps the targets' own
    Given Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    And the hub has synced with Garmin
    And the owner renamed activity 101 in Garmin Connect to "Coffee ride"
    When the hub syncs with Garmin
    Then activity 101's description is ""
    And activity 101's empty description is not sent with its name

  Scenario: Older names are not read again
    Given Garmin has activity 101 "Old ride" started "2026-11-01 08:00"
    And the hub has synced with Garmin
    And the owner renamed activity 101 in Garmin Connect to "Renamed long after"
    When the hub syncs with Garmin
    Then activity 101 is named "Old ride"

  Scenario: Climbing corrected in Garmin Connect becomes the hub's, however old the activity is
    Given Garmin has activity 101 "Old ride" started "2026-06-05 08:00"
    And the hub has synced with Garmin
    And the owner corrected the climbing of activity 101 in Garmin Connect to 696.3 meters
    When the hub syncs with Garmin
    Then activity 101 has 696.3 meters of climbing
    And activity 101 is named "Old ride"
    And activity 101's name is owed nowhere

  Scenario: That an activity was virtual is taken from Garmin, however old it is
    Given Garmin has activity 101 "Game hills" started "2026-06-05 08:00"
    And the hub has synced with Garmin
    And Garmin lists activity 101 as a "virtual_ride" activity
    When the hub syncs with Garmin
    Then the activity named "Game hills" is a "virtual_ride" activity
    And activity 101's name is owed nowhere

  Scenario: Any other sport stays as the hub has it
    Given Garmin has activity 101 "Old ride" started "2026-06-05 08:00"
    And the hub has synced with Garmin
    And Garmin lists activity 101 as a "hiking" activity
    When the hub syncs with Garmin
    Then the activity named "Old ride" is a "cycling" activity

  Scenario: A new activity's name goes out; history keeps the names it has elsewhere
    Given Garmin has activity 101 "Today's ride" started "2026-12-12 07:00"
    And Garmin has activity 102 "Last month's ride" started "2026-11-12 07:00"
    When the hub syncs with Garmin
    Then activity 101's name is owed to Strava and Ride with GPS
    And activity 102's name is owed nowhere

  Scenario: A manual entry has no file
    Given Garmin has a manual activity 103 "Gym" started "2026-12-11 18:00"
    When the hub syncs with Garmin
    Then the hub has 1 activity
    And activity 103 has no file

  Scenario: When Garmin cannot be read the sync stops and says why
    Given Garmin cannot be read: "No Garmin Personal API key is set."
    When the hub syncs with Garmin
    Then the sync stopped with "No Garmin Personal API key is set."
    And the last sync is reported as stopped with "No Garmin Personal API key is set."

  Scenario: An activity the hub has from a Strava export is linked, not added twice
    Given the Strava export "uploads/strava.zip" has "Hill repeats" started "2026-12-10 08:00" with the FIT file "activities/9.fit.gz"
    And the owner imported the Strava export "uploads/strava.zip"
    And Garmin has activity 101 "Budapest Cycling" started "2026-12-10 08:01"
    When the hub syncs with Garmin
    Then the hub has 1 activity
    And the activity named "Hill repeats" is known to Garmin as 101
    And Garmin was asked for 0 files

  Scenario: A history comes in batch after batch, without waiting for the next hour
    Given Garmin has 60 activities
    When the hub syncs with Garmin
    Then the hub has 50 activities
    And the sync carries on with the rest shortly
    When the hub syncs with Garmin
    Then the hub has 60 activities
    And the sync waits for the next hourly run
