Feature: The routes on the owner's site
  The owner can show every way they went on the map of their site, as faint lines. Anyone sees them,
  so they say nothing but where: not what, when, in which order or what belongs together. They are
  made in advance: whoever looks at the site gets what was stored, and nothing else can be asked.

  Rules:
  - Nothing is shown until the owner turns it on. Turned off, what was stored is deleted at once.
  - The routes are simplified to 50 meters and cut where the hub's own are cut.
  - In the order of their own text, which says nothing.
  - Not on it: whatever was virtual (a ride, a run or another), whatever ended less than 24 hours ago (with its pauses, which its duration
    leaves out), what never leaves one place, and the activities the owner keeps off.
  - Made anew every night, and at once when the owner turns it on, keeps an activity off or puts it
    back, when an activity is removed, or Garmin says that one was virtual. Kept only when it is different.
  - Keeping an activity off changes nothing else, and sends nothing to Strava or Ride with GPS.

  Background:
    Given it is "2026-12-14 12:00" now

  Scenario: Off at first
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    When the night's work on the site is done
    Then the site shows no map
    And the owner sees that their routes are not shown

  Scenario: Turned on, and off again
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    When the owner shows their routes on the site
    Then the site shows the lines "10.000,20.000; 10.008,20.000"
    And the owner sees that 1 route is shown, renewed at "2026-12-14 12:00"
    When the owner takes their routes off the site
    Then the site shows no map
    And the owner sees that their routes are not shown

  Scenario: Shown with nothing to show yet
    When the owner shows their routes on the site
    Then the site shows an empty map
    And the owner sees that 0 routes are shown, renewed at "2026-12-14 12:00"

  Scenario: Coarser than in the hub, and cut at the same pauses
    Given the hub has activity 101 recorded through "10.0000,20.0000; 10.0010,20.0003; 10.0020,20.0000; none; none; 10.0060,20.0000; 10.0080,20.0000; 10.0080,20.0020"
    And the starts and ends are looked for
    When the owner shows their routes on the site
    Then the site shows the lines "10.000,20.000; 10.002,20.000 | 10.006,20.000; 10.008,20.000; 10.008,20.002"
    And the owner sees that 1 route is shown, renewed at "2026-12-14 12:00"

  Scenario: The order does not say which came first
    Given the hub has activity 101 recorded through "10.020,20.000; 10.028,20.000"
    And the hub has activity 102 recorded through "10.000,20.000; 10.008,20.000"
    And the hub has activity 103 recorded through "10.010,20.000; 10.018,20.000"
    And the starts and ends are looked for
    When the owner shows their routes on the site
    Then the site's lines are in the order of their text
    And the owner sees that 3 routes are shown, renewed at "2026-12-14 12:00"

  Scenario: Virtual rides, indoors, and what never leaves one place are not on it
    Given the hub has the "virtual_ride" activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the hub has activity 102 recorded through "none; none"
    And the hub has activity 103 recorded through "10.0000,20.0000; 10.0002,20.0000; 10.0000,20.0000"
    And the hub has the "virtual_run" activity 104 recorded through "10.000,20.000; 10.008,20.000"
    And the hub has the "virtual_row" activity 105 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    When the owner shows their routes on the site
    Then the site shows an empty map

  Scenario: The last 24 hours are not on it
    Given it is "2026-12-13 08:59" now
    And the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    When the owner shows their routes on the site
    Then the site shows an empty map
    Given it is "2026-12-13 09:00" now
    When the night's work on the site is done
    Then the site shows the lines "10.000,20.000; 10.008,20.000"

  Scenario: The 24 hours begin at the real end, after the pauses
    Given it is "2026-12-14 17:59" now
    And the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000", paused, and ended at "2026-12-13 18:00"
    And the starts and ends are looked for
    When the owner shows their routes on the site
    Then the site shows an empty map
    Given it is "2026-12-14 18:00" now
    When the night's work on the site is done
    Then the site shows the lines "10.000,20.000; 10.008,20.000"

  Scenario: Not on it while the hub does not know when it ended
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And activity 101 was read before the time of its end was kept
    When the owner shows their routes on the site
    Then the site shows an empty map
    When the starts and ends are looked for
    And the night's work on the site is done
    Then the site shows the lines "10.000,20.000; 10.008,20.000"

  Scenario: A new activity comes with the night's work
    Given the owner shows their routes on the site
    And the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    Then the site shows an empty map
    When the night's work on the site is done
    Then the site shows the lines "10.000,20.000; 10.008,20.000"

  Scenario: A night without news changes nothing
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    And the owner shows their routes on the site
    And it is "2026-12-15 02:30" now
    When the night's work on the site is done
    Then the owner sees that 1 route is shown, renewed at "2026-12-14 12:00"

  Scenario: An activity is kept off, and put back
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the hub has activity 102 recorded through "11.000,20.000; 11.008,20.000"
    And the starts and ends are looked for
    And the owner shows their routes on the site
    When the owner keeps activity 101 off their site
    Then the site shows the lines "11.000,20.000; 11.008,20.000"
    And activity 101 is marked as kept off the site
    And activity 102 is not marked as kept off the site
    And activity 101's name is owed nowhere
    And the hub announced "activities.activity.keptOffSite"
    When the owner puts activity 101 back on their site
    Then the site shows the lines "10.000,20.000; 10.008,20.000 | 11.000,20.000; 11.008,20.000"
    And activity 101 is not marked as kept off the site
    And the hub announced "activities.activity.putBackOnSite"

  Scenario: Kept off before the routes are shown
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    When the owner keeps activity 101 off their site
    Then the site shows no map
    When the owner shows their routes on the site
    Then the site shows an empty map

  Scenario: Kept off twice announces it once
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    When the owner keeps activity 101 off their site
    And the owner keeps activity 101 off their site
    Then the hub announced "activities.activity.keptOffSite" once

  Scenario: There is no such activity to keep off
    When the owner keeps an unknown activity off their site
    Then it is refused: there is no such activity

  Scenario: A duplicate that is merged away takes its line along, and its place off the site
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the hub has the activity "Owl Rock" from a Strava export, started "2026-12-12 08:00"
    And the activity from the Strava export went through "10.000,20.001; 10.008,20.001"
    And the starts and ends are looked for
    And the owner shows their routes on the site
    Then the owner sees that 2 routes are shown, renewed at "2026-12-14 12:00"
    When the duplicates are merged
    Then the site shows the lines "10.000,20.000; 10.008,20.000"

  Scenario: Garmin says that an activity was virtual
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the starts and ends are looked for
    And the owner shows their routes on the site
    And Garmin has activity 101 "Game hills" started "2026-12-12 08:00"
    And Garmin lists activity 101 as a "virtual_ride" activity
    When the hub syncs with Garmin
    Then the site shows an empty map

  Scenario Outline: Garmin has an activity from a Strava export, and says that it was virtual
    Given the hub has the activity "Owl Rock" from a Strava export, started "2026-12-12 08:00"
    And the activity from the Strava export went through "10.000,20.001; 10.008,20.001"
    And the starts and ends are looked for
    And the owner shows their routes on the site
    And Garmin has activity 101 "Game hills" started "2026-12-12 08:00"
    And Garmin lists activity 101 as a "virtual_run" activity
    And the Garmin export "uploads/garmin.zip" lists the "virtual_run" activity 101 "Game hills" started "2026-12-12 08:00"
    When <Garmin is read>
    Then the site shows an empty map
    And the activity named "Owl Rock" is a "virtual_run" activity

    Examples:
      | Garmin is read                                           |
      | the hub syncs with Garmin                                |
      | the owner imports the Garmin export "uploads/garmin.zip" |

  Scenario: What was kept off stays off when it is merged
    Given the hub has activity 101 recorded through "10.000,20.000; 10.008,20.000"
    And the hub has the activity "Owl Rock" from a Strava export, started "2026-12-12 08:00"
    And the starts and ends are looked for
    And the owner shows their routes on the site
    And the owner keeps the activity from the Strava export off their site
    When the duplicates are merged
    Then activity 101 is marked as kept off the site
    And the site shows an empty map
