Feature: Import a Strava export
  The owner's Strava export (their own data, uploaded to the hub's files) brings the names given on
  Strava to the activities the hub has, matched by start time (within two minutes). A name is taken
  only while the activity still has the name Garmin gave it: an export is old history and does not
  undo a rename made since (nor, imported again, the rename of an activity that came from it). Activities the hub does not have come in from the export's activity files, kept in their own format.

  Rules for an activity the hub lacks:
  - A FIT file (from a Garmin or other device) says the sport and the numbers itself.
  - A GPX file (recorded in Strava's app) or a TCX file says neither: the numbers are the export
    line's, as Strava shows them (elapsed time, distance, climbing), and the sport comes from the
    line's Strava type: a ride is a road ride, a workout indoor cardio, a walk, hike or run and
    alpine skiing what Garmin calls them; any other type is "other".
  - Whatever Strava calls virtual, or the file itself does, is one, a ride, a run or anything else
    (a FIT file often says only cycling or running): the owner was not where its track is, so it is on
    no map of the places they were.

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

  Scenario: An activity the hub lacks comes from its GPX file, with the numbers Strava shows
    Given the Strava export "uploads/export.zip" has these lines:
      | type | name                | started          | file                  | points | elapsed seconds | distance meters | climbing meters |
      | Ride | Maroslele es vissza | 2023-05-05 14:38 | activities/9015.gpx   | 3      | 4200            | 34620.5         | 120             |
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 1 activity
    And the activity named "Maroslele es vissza" came from the Strava export, with its file kept as plain GPX
    And the activity named "Maroslele es vissza" is a "cycling" activity of 34620.5 meters in 4200 seconds, climbing 120 meters
    And the track of the activity named "Maroslele es vissza" has 3 points

  Scenario: An activity the hub lacks comes from its TCX file
    Given the Strava export "uploads/export.zip" has these lines:
      | type | name        | started          | file                    | points | elapsed seconds | distance meters | climbing meters |
      | Hike | Morning Hike | 2023-10-07 06:10 | activities/1000.tcx.gz | 2      | 12277           | 20630           | 850             |
    When the owner imports the Strava export "uploads/export.zip"
    Then the activity named "Morning Hike" came from the Strava export, with its file kept as plain TCX
    And the activity named "Morning Hike" is a "hiking" activity of 20630 meters in 12277 seconds, climbing 850 meters
    And the track of the activity named "Morning Hike" has 2 points

  Scenario: A workout without GPS points still comes in
    Given the Strava export "uploads/export.zip" has these lines:
      | type    | name             | started          | file                 | points | elapsed seconds | distance meters | climbing meters |
      | Workout | Beat Saber torna | 2025-05-05 16:00 | activities/1438.gpx  | 0      | 1800            | 0               | 0               |
    When the owner imports the Strava export "uploads/export.zip"
    Then the activity named "Beat Saber torna" is a "indoor_cardio" activity of 0 meters in 1800 seconds, climbing 0 meters
    And the track of the activity named "Beat Saber torna" has 0 points

  Scenario Outline: The sport of a GPX activity comes from its Strava type
    Given the Strava export "uploads/export.zip" has these lines:
      | type   | name  | started          | file              | points | elapsed seconds | distance meters | climbing meters |
      | <type> | Outing | 2024-03-25 10:00 | activities/1.gpx | 1      | 600             | 1000            | 10              |
    When the owner imports the Strava export "uploads/export.zip"
    Then the activity named "Outing" is a "<sport>" activity

    Examples:
      | type         | sport         |
      | Ride         | cycling       |
      | Walk         | walking       |
      | Hike         | hiking        |
      | Run          | running       |
      | Alpine Ski   | resort_skiing |
      | Workout      | indoor_cardio |
      | Virtual Ride | virtual_ride  |
      | Virtual Run  | virtual_run   |
      | Virtual Row  | virtual_row   |
      | Kayaking     | other         |

  Scenario Outline: What Strava calls virtual is, though its FIT file says plain cycling
    Given the Strava export "uploads/export.zip" has the "<type>" "Game hills" started "2024-01-10 18:00" with the FIT file "activities/7.fit.gz"
    When the owner imports the Strava export "uploads/export.zip"
    Then the activity named "Game hills" is a "<sport>" activity

    Examples:
      | type         | sport        |
      | Virtual Ride | virtual_ride |
      | Virtual Run  | virtual_run  |

  Scenario: What the FIT file calls virtual is, though Strava says plain ride
    Given the Strava export "uploads/export.zip" has "Game hills" started "2024-01-10 18:00" with the FIT file "activities/7.fit.gz", which says it was virtual
    When the owner imports the Strava export "uploads/export.zip"
    Then the activity named "Game hills" is a "virtual_ride" activity

  Scenario: Importing an export with a GPX activity again adds nothing
    Given the Strava export "uploads/export.zip" has these lines:
      | type | name     | started          | file                | points | elapsed seconds | distance meters | climbing meters |
      | Walk | Old walk | 2025-09-27 16:54 | activities/1595.gpx | 2      | 3340            | 1476.5          | 0               |
    And the owner imported the Strava export "uploads/export.zip"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 1 activity
    And the import skipped 1 line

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

  Scenario: A line without a file is left out
    Given the Strava export "uploads/export.zip" has "Treadmill" started "2022-05-02 09:00"
    When the owner imports the Strava export "uploads/export.zip"
    Then the hub has 0 activities
    And the import skipped 1 line

  Scenario: Something that is not an export
    When the owner imports the Strava export "uploads/holiday.jpg"
    Then the import failed: "uploads/holiday.jpg is not a Strava export."
