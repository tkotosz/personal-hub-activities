Feature: Import a Strava export
  The owner's Strava export (their own data, uploaded to the hub's files) brings the names given on
  Strava to the activities the hub has, matched by start time (within two minutes). A name is taken
  only while the activity still has the name Garmin gave it: an export is old history and does not
  undo a rename made since (nor, imported again, the rename of an activity that came from it). Activities the hub does not have come in from the export's FIT files.

  Background:
    Given it is "2026-12-12 12:00" now

  Scenario: Names for the activities the hub has
    Given the hub has activity 101 "Budapest Cycling" started "2023-11-20 06:42"
    And the Strava export "uploads/export.zip" has "Morning loop" started "2023-11-20 06:43"
    When the owner imports the Strava export "uploads/export.zip"
    Then activity 101 is named "Morning loop"
    And the import named 1 activity

  Scenario: A name changed since is kept
    Given the hub has activity 101 "Budapest Cycling" started "2023-11-20 06:42"
    And the owner renamed activity 101 in the hub to "Hill repeats"
    And the Strava export "uploads/export.zip" has "Morning loop" started "2023-11-20 06:42"
    When the owner imports the Strava export "uploads/export.zip"
    Then activity 101 is named "Hill repeats"
    And the import skipped 1 line

  Scenario: An activity the hub lacks comes from its FIT file
    Given the Strava export "uploads/export.zip" has "Old tour" started "2022-05-01 09:00" with the FIT file "activities/9.fit.gz"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 1 activity
    And the activity named "Old tour" came from the Strava export, with its file kept as plain FIT

  Scenario: Importing an export again does not undo a rename of an activity that came from it
    Given the Strava export "uploads/export.zip" has "Old tour" started "2022-05-01 09:00" with the FIT file "activities/9.fit.gz"
    And the owner imported the Strava export "uploads/export.zip"
    And the owner renamed the activity named "Old tour" in the hub to "Tour of the lakes"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 1 activity
    And the activity named "Tour of the lakes" came from the Strava export, with its file kept as plain FIT
    And the import skipped 1 line

  Scenario: Strava's date minutes off the recording, and another name for the sport: still the same activity
    Given the hub has the "resort_skiing" activity 101 "Resort Skiing" started "2026-01-04 10:02"
    And the Strava export "uploads/export.zip" has the "alpine skiing" "Ski day" dated "2026-01-04 10:11" whose FIT file "activities/5.fit.gz" started "2026-01-04 10:02"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 1 activity
    And activity 101 is named "Ski day"

  Scenario: A long ride Strava dates a few minutes late is the Garmin ride
    Given the hub has the "gravel_cycling" activity 102 "Budapest Gravel" started "2026-07-16 06:39"
    And the Strava export "uploads/export.zip" has the "cycling" "Lake tour" dated "2026-07-16 06:42" whose FIT file "activities/6.fit.gz" started "2026-07-16 06:39"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 1 activity
    And activity 102 is named "Lake tour"

  Scenario: A name from Strava's export is owed to Ride with GPS, not to Strava, which has it
    Given the hub has activity 101 "Budapest Cycling" started "2023-11-20 06:42"
    And the Strava export "uploads/export.zip" has "Morning loop" started "2023-11-20 06:42"
    When the owner imports the Strava export "uploads/export.zip"
    Then activity 101's name is owed to Ride with GPS only

  Scenario: Strava pushes owed for the export's names are dropped; a rename since keeps its push
    Given the hub has activity 101 "Morning loop" started "2023-11-20 06:42"
    And the hub has activity 102 "Coffee ride" started "2023-11-21 07:00"
    And activity 101's name was owed to Strava and Ride with GPS
    And activity 102's name was owed to Strava and Ride with GPS
    And the Strava export "uploads/export.zip" has "Morning loop" started "2023-11-20 06:42"
    And the Strava export "uploads/export.zip" has "Hill repeats" started "2023-11-21 07:00"
    When the Strava pushes for the names in "uploads/export.zip" are dropped
    Then 1 Strava push was dropped
    And activity 101's name is owed to Ride with GPS only
    And activity 102's name is owed to Strava and Ride with GPS

  Scenario: A line without a FIT file is left out
    Given the Strava export "uploads/export.zip" has "Treadmill" started "2022-05-02 09:00"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 0 activities
    And the import skipped 1 line

  Scenario: Something that is not an export
    When the owner imports the Strava export "uploads/holiday.jpg"
    Then the import failed: "uploads/holiday.jpg is not a Strava export."
