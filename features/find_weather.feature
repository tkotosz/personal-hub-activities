Feature: The weather an activity had
  The hub looks up the weather of each activity, so the owner remembers why a ride was slow.

  Rules:
  - The weather is asked for along the track: at the start, every half an hour and at the end, each
    where the owner was then; a long activity more sparsely, never more than 12 times.
  - The temperature and the wind are averages, the gust is the strongest one. The sky is rain or snow
    when it fell at any of the points, otherwise the most common one.
  - Each activity is looked up once, newest first. When the source is down, it is tried again later.
  - Virtual activities have none: their track is not where the owner was. What was looked up before Garmin said
    that an activity was virtual goes. Nor has an activity without positions any.

  Background:
    Given it is "2026-12-12 20:00" now
    And from "00:00" on it was 4 °C, felt like 1 °C, with wind of 3 m/s from 350° and gusts of 6 m/s
    And from "09:00" on it was 11 °C, felt like 9 °C, with wind of 5 m/s from 10° and gusts of 9 m/s

  Scenario: The weather along the way
    Given the hub has the "cycling" activity 101 recorded from "2026-12-12 08:00" for 90 minutes
    When the weather is looked up
    Then the weather was asked for "08:00, 08:30, 09:00, 09:30"
    And activity 101 had 7.5 °C, from 4 °C to 11 °C, and felt like 5 °C
    And activity 101 had wind of 4 m/s from 3° and gusts of 9 m/s

  Scenario: A long day is asked about more sparsely
    Given the hub has the "cycling" activity 101 recorded from "2026-12-12 06:00" for 660 minutes
    When the weather is looked up
    Then the weather was asked for "06:00, 07:00, 08:00, 09:00, 10:00, 11:00, 12:00, 13:00, 14:00, 15:00, 16:00, 17:00"

  Scenario: An activity is looked up once
    Given the hub has the "cycling" activity 101 recorded from "2026-12-12 08:00" for 20 minutes
    When the weather is looked up
    And the weather is looked up
    Then the weather was asked for a single time

  Scenario: What was virtual has no weather
    Given the hub has the "virtual_ride" activity 101 recorded from "2026-12-12 08:00" for 20 minutes
    And the hub has the "virtual_run" activity 102 recorded from "2026-12-12 09:00" for 20 minutes
    When the weather is looked up
    Then the weather was not asked for
    And activity 101 has no weather

  Scenario: Garmin says later that an activity was virtual
    Given the hub has the "cycling" activity 101 recorded from "2026-12-12 08:00" for 20 minutes
    And Garmin has activity 101 "Game hills" started "2026-12-12 08:00"
    When the weather is looked up
    Then activity 101 had 4 °C, from 4 °C to 4 °C, and felt like 1 °C
    When Garmin lists activity 101 as a "virtual_ride" activity
    And the hub syncs with Garmin
    Then activity 101 has no weather
    And no weather is left to look up

  Scenario Outline: Garmin has an activity from a Strava export, and says that it was virtual
    Given the hub has the activity "Owl Rock" from a Strava export, recorded from "2026-12-12 08:00" for 20 minutes
    And Garmin has activity 101 "Game hills" started "2026-12-12 08:00"
    And Garmin lists activity 101 as a "virtual_run" activity
    And the Garmin export "uploads/garmin.zip" lists the "virtual_run" activity 101 "Game hills" started "2026-12-12 08:00"
    When the weather is looked up
    Then the weather was asked for a single time
    When <Garmin is read>
    Then activity 101 has no weather

    Examples:
      | Garmin is read                                           |
      | the hub syncs with Garmin                                |
      | the owner imports the Garmin export "uploads/garmin.zip" |

  Scenario: An activity indoors has no weather, and is not looked at again
    Given the hub has the "indoor_cycling" activity 101 recorded indoors from "2026-12-12 08:00"
    When the weather is looked up
    Then the weather was not asked for
    And activity 101 has no weather
    And no weather is left to look up

  Scenario: The source is down and no other activity is left: nothing more to do for now
    Given the hub has the "cycling" activity 101 recorded from "2026-12-12 08:00" for 20 minutes
    And the weather is down
    When the weather is looked up
    Then the look-up stopped early
    And no other batch follows

  Scenario: The source is down: that activity waits, the others go on
    Given the hub has the "cycling" activity 101 recorded from "2026-12-12 08:00" for 20 minutes
    And the hub has the "cycling" activity 102 recorded from "2026-12-12 10:00" for 20 minutes
    And the weather is down
    When the weather is looked up
    Then the look-up stopped early
    And the others are looked up in the next batch
    And activity 102 has no weather
    When the weather is back
    And the weather is looked up
    Then activity 101 had 4 °C, from 4 °C to 4 °C, and felt like 1 °C
    And activity 102 has no weather
    When it is an hour later and the weather is looked up
    Then activity 102 had 11 °C, from 11 °C to 11 °C, and felt like 9 °C
