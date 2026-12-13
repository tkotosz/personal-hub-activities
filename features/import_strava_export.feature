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

  Scenario: A line without a FIT file is left out
    Given the Strava export "uploads/export.zip" has "Treadmill" started "2022-05-02 09:00"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 0 activities
    And the import skipped 1 line

  Scenario: Something that is not an export
    When the owner imports the Strava export "uploads/holiday.jpg"
    Then the import failed: "uploads/holiday.jpg is not a Strava export."
