Feature: Import a Garmin export
  The owner's Garmin history can come in at once from their Garmin account export (a ZIP they
  uploaded to the hub's files), instead of in the sync's batches. The export lists the activities;
  their FIT files are among many other files (monitoring, settings, …) and are found by start time.
  Afterwards the sync knows every activity by its Garmin id, so nothing comes in twice.

  Background:
    Given it is "2026-12-12 12:00" now

  Scenario: An activity the hub lacks comes in with its file
    Given the Garmin export "uploads/garmin.zip" lists activity 201 "Morning Ride" started "2024-05-01 07:00" with its file
    When the owner imports the Garmin export "uploads/garmin.zip"
    Then the hub has 1 activity
    And activity 201 is named "Morning Ride"
    And activity 201's original file is kept in the activities folder
    And the hub announced "activities.activity.imported"

  Scenario: Files of another kind or another time are left out
    Given the Garmin export "uploads/garmin.zip" lists activity 201 "Morning Ride" started "2024-05-01 07:00"
    And the Garmin export "uploads/garmin.zip" has a monitoring file created "2024-05-01 07:00"
    And the Garmin export "uploads/garmin.zip" has an activity file created "2024-05-02 07:00"
    When the owner imports the Garmin export "uploads/garmin.zip"
    Then the hub has 1 activity
    And activity 201 has no file
    And the Garmin import added 1 activity without a file

  Scenario: An activity the hub has from Garmin is left as it is
    Given the hub has activity 201 "Coffee ride" started "2024-05-01 07:00"
    And the Garmin export "uploads/garmin.zip" lists activity 201 "Morning Ride" started "2024-05-01 07:00" with its file
    When the owner imports the Garmin export "uploads/garmin.zip"
    Then the hub has 1 activity
    And activity 201 is named "Coffee ride"

  Scenario: An activity the hub has from a Strava export is linked, not added twice
    Given the Strava export "uploads/strava.zip" has "Hill repeats" started "2024-05-01 07:00" with the FIT file "activities/9.fit.gz"
    And the owner imported the Strava export "uploads/strava.zip"
    And the Garmin export "uploads/garmin.zip" lists activity 201 "Morning Ride" started "2024-05-01 07:00:40" with its file
    When the owner imports the Garmin export "uploads/garmin.zip"
    Then the hub has 1 activity
    And the activity named "Hill repeats" is known to Garmin as 201

  Scenario: Importing the export again adds nothing
    Given the Garmin export "uploads/garmin.zip" lists activity 201 "Morning Ride" started "2024-05-01 07:00" with its file
    And the owner imported the Garmin export "uploads/garmin.zip"
    When the owner imports the Garmin export "uploads/garmin.zip"
    Then the hub has 1 activity

  Scenario: The sync afterwards finds the imported activities
    Given the Garmin export "uploads/garmin.zip" lists activity 201 "Morning Ride" started "2024-05-01 07:00" with its file
    And the owner imported the Garmin export "uploads/garmin.zip"
    And Garmin has activity 201 "Morning Ride" started "2024-05-01 07:00"
    When the hub syncs with Garmin
    Then the hub has 1 activity
    And Garmin was asked for 0 files

  Scenario: A file that is not a Garmin export
    When the owner imports the Garmin export "uploads/other.zip"
    Then the Garmin import failed: "uploads/other.zip is not a Garmin export."
