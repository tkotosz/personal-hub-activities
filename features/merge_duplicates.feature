Feature: Merging activities a Strava export added twice
  An earlier Strava export import matched on Strava's "Activity Date", which can be minutes off
  the recording's start, and added some Garmin activities a second time. The merge folds each into
  the Garmin activity that starts within two minutes of it.

  Background:
    Given it is "2026-12-13 12:00" now

  Scenario: The Garmin activity takes the export's name; the duplicate and its file go
    Given the hub has the "resort_skiing" activity 101 "Resort Skiing" started "2026-01-04 10:02"
    And the hub has the activity "Ski day" from a Strava export, started "2026-01-04 10:02"
    When the duplicates are merged
    Then the merge merged 1 activity
    And the hub has 1 activity
    And activity 101 is named "Ski day"
    And activity 101's name is owed to Ride with GPS only
    And no activity from a Strava export is left, nor its file
    And the hub announced "activities.activity.merged"

  Scenario: A Garmin activity renamed since keeps its name
    Given the hub has activity 102 "Budapest Cycling" started "2026-07-16 06:39"
    And the owner renamed activity 102 in the hub to "Lake tour"
    And the hub has the activity "Long ride" from a Strava export, started "2026-07-16 06:39"
    When the duplicates are merged
    Then the merge merged 1 activity
    And activity 102 is named "Lake tour"
    And no activity from a Strava export is left, nor its file

  Scenario: An activity only Strava has stays
    Given the hub has activity 103 "Budapest Cycling" started "2025-10-30 07:15"
    And the hub has the activity "Zwift" from a Strava export, started "2025-10-30 15:29"
    When the duplicates are merged
    Then the merge merged 0 activities
    And the hub has 2 activities

  Scenario: A second run finds nothing to merge
    Given the hub has the "resort_skiing" activity 101 "Resort Skiing" started "2026-01-04 10:02"
    And the hub has the activity "Ski day" from a Strava export, started "2026-01-04 10:02"
    And the duplicates are merged
    When the duplicates are merged
    Then the merge merged 0 activities
    And the hub has 1 activity
