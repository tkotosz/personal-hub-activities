Feature: The hub's own lines on Strava
  The hub adds lines of its own below the description on Strava: the summits the activity reached, the
  towns that were new and the weather it had. They take the place of the apps that did so before.

  Rules:
  - The hub's description stays the owner's text. The lines are only added when it is sent, and only
    to Strava.
  - Only activities that started from a set day on get lines (here "2027-01-01"). What stands on
    Strava below an older one is another app's, and is left alone.
  - A name never waits for the lines: they follow with the next names that are sent.
  - A Strava export has the hub's lines in its descriptions: an import leaves them out. The lines of
    other apps stay.
  - A summit no earlier activity reached is marked as new.
  - The towns no earlier activity was in are named, eight at most.
  - While it is not known which summits and towns an activity reached, or an earlier one, as only then is it known
    which are new, no line is compared: what stands on Strava stays. A name that is sent then takes the lines last sent
    along.
  - Below the summits are the distance, the climbing and the number of different summits and towns of the activity's
    year so far, with itself: rides together, walks, hikes and runs together, and swims. Virtual rides count, as in Strava's own totals,
    but have no line themselves.

  Background:
    Given it is "2027-01-02 12:00" now
    And the hub has activity 101 "Riverton Cycling" started "2027-01-02 08:00"

  Scenario: Below the owner's text
    Given the owner renamed activity 101 in the hub to "Coffee ride" with the description "With Alex."
    And activity 101 had 7 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      With Alex.

      🚴 2027: ➡️ 20 km • ⬆️ 150 m
      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """
    And activity 101's description is "With Alex."
    And activity 101's name is owed to Ride with GPS only

  Scenario: Without a text of the owner
    Given activity 101 had 7 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 20 km • ⬆️ 150 m
      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: The temperature changed a lot
    Given activity 101 had from 4 °C to 11 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 20 km • ⬆️ 150 m
      🌡️ 4–11 °C (feels like 5 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: Around freezing
    Given activity 101 had from -3 °C to 2 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 20 km • ⬆️ 150 m
      🌡️ -3 to 2 °C (feels like -4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario Outline: The sky is the sign at its beginning
    Given activity 101 had 7 °C under a "<sky>" sky by <time>
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 20 km • ⬆️ 150 m
      <sign> 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """
    When the Strava export "activities/export.zip" has "Coffee ride" started "2027-01-02 08:00" described as:
      """
      With Alex.

      <sign> 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """
    And the owner imports the Strava export "activities/export.zip"
    Then activity 101's description is "With Alex."

    Examples:
      | sky           | time  | sign |
      | CLEAR         | day   | ☀️   |
      | CLEAR         | night | 🌙   |
      | MOSTLY_CLEAR  | day   | 🌤️   |
      | PARTLY_CLOUDY | day   | ⛅   |
      | OVERCAST      | day   | ☁️   |
      | FOG           | day   | 🌫️   |
      | SHOWERS       | day   | 🌦️   |
      | HEAVY_RAIN    | day   | 🌧️   |
      | FREEZING_RAIN | day   | 🧊   |
      | SNOW          | day   | 🌨️   |
      | HEAVY_SNOW    | day   | ❄️   |
      | THUNDERSTORM  | day   | ⛈️   |
      | UNKNOWN       | day   | 🌡️   |

  Scenario: The weather comes later than the name
    Given the owner renamed activity 101 in the hub to "Coffee ride"
    When the names owed are sent
    Then Strava has activity 101 named "Coffee ride"
    And Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 20 km • ⬆️ 150 m
      """
    When activity 101 had 7 °C
    And it is 15 minutes later and the names owed are sent
    Then Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 20 km • ⬆️ 150 m
      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: Lines already on Strava are not sent again
    Given activity 101 had 7 °C
    And the names owed are sent
    When it is 15 minutes later and the names owed are sent
    Then Strava was sent activity 101 once

  Scenario: A line that goes away is taken off Strava, also when nothing is left
    Given the hub has the "kayaking" activity 102 "Lakeside Kayaking" started "2027-01-02 09:00"
    And activity 102 had 7 °C
    And the names owed are sent
    When activity 102's weather turns out to be unknown
    And it is 15 minutes later and the names owed are sent
    Then Strava has an empty description for activity 102

  Scenario: An activity from before the lines began keeps what it has
    Given the hub has activity 102 "Lakeside Cycling" started "2026-12-31 08:00"
    And activity 102 had 7 °C
    When the names owed are sent
    Then Strava has not been sent activity 102
    Given the owner renamed activity 102 in the hub to "Last ride of the year"
    When the names owed are sent
    Then Strava has activity 102 named "Last ride of the year"
    And Strava's description of activity 102 was left alone

  Scenario: Ride with GPS gets the owner's text only
    Given activity 101 is linked to Ride with GPS trip "77"
    And the owner renamed activity 101 in the hub to "Coffee ride" with the description "With Alex."
    And activity 101 had 7 °C
    When the names owed are sent
    Then Ride with GPS has activity 101 described as "With Alex."

  Scenario: An activity that never reached Strava is given up on once
    Given activity 101 had 7 °C
    And Strava does not have the activity yet
    When it is 24 hours later and the names owed are sent
    Then activity 101's name is owed nowhere
    When it is 1 hours later and the names owed are sent
    Then activity 101's name is owed nowhere

  Scenario: The lines do not shorten the wait after a failure
    Given the owner renamed activity 101 in the hub to "Coffee ride"
    And Strava does not have the activity yet
    And the names owed are sent
    And activity 101 had 7 °C
    And Strava has the activity now
    When it is 10 minutes later and the names owed are sent
    Then Strava has not been sent activity 101
    When it is 5 minutes later and the names owed are sent
    Then Strava has activity 101 named "Coffee ride"

  Scenario: A change long after the activity is not sent
    Given it is "2027-02-10 12:00" now
    And activity 101 had 7 °C
    When the names owed are sent
    Then Strava has not been sent activity 101

  Scenario: An import of a Strava export leaves the hub's lines out
    Given the Strava export "activities/export.zip" has "Coffee ride" started "2027-01-02 08:00" described as:
      """
      With Alex.

      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """
    When the owner imports the Strava export "activities/export.zip"
    Then activity 101 is named "Coffee ride"
    And activity 101's description is "With Alex."

  Scenario: The summits come first, in the order they were reached
    Given activity 101 reached the summits:
      | name         | height |
      | Lantern Rock |        |
      | Kettle Hill  | 1204   |
    And activity 101 had 7 °C
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      ⛰️ Lantern Rock 🆕 • ⛰️ Kettle Hill (1,204 m) 🆕
      🚴 2027: ➡️ 20 km • ⬆️ 150 m • ⛰️ 2
      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: Only a summit reached for the first time is marked as new
    Given the hub has the "hiking" activity 90 "Riverton Hiking" started "2026-06-01 07:00"
    And activity 90 reached the summits:
      | name        | height |
      | Kettle Hill | 1204   |
    And activity 101 reached the summits:
      | name         | height |
      | Kettle Hill  | 1204   |
      | Lantern Rock |        |
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      ⛰️ Kettle Hill (1,204 m) • ⛰️ Lantern Rock 🆕
      🚴 2027: ➡️ 20 km • ⬆️ 150 m • ⛰️ 2
      """

  Scenario: Without a summit, only the totals of the year so far
    Given the hub has the "hiking" activity 90 "Riverton Hiking" started "2027-01-01 07:00"
    And the hub has the "road_biking" activity 91 "Riverton Cycling" started "2027-01-01 10:00"
    And the hub has the "virtual_ride" activity 92 "Virtual Cycling" started "2027-01-01 18:00"
    And the hub has the "cycling" activity 93 "Lakeside Cycling" started "2026-12-31 08:00"
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 60 km • ⬆️ 450 m
      """
    Given the hub has the "cycling" activity 102 "Evening Cycling" started "2027-01-02 11:00"
    When it is 15 minutes later and the names owed are sent
    Then Strava was sent activity 101 once

  Scenario: A summit counts once a year, for rides and for walks each
    Given the hub has the "cycling" activity 90 "Lakeside Cycling" started "2026-12-31 08:00"
    And activity 90 reached the summits:
      | name        | height |
      | Cedar Point | 612    |
    And the hub has the "hiking" activity 91 "Riverton Hiking" started "2027-01-01 07:00"
    And activity 91 reached the summits:
      | name       | height |
      | Birch Knob | 804    |
    And the hub has the "road_biking" activity 92 "Riverton Cycling" started "2027-01-01 10:00"
    And activity 92 reached the summits:
      | name         | height |
      | Kettle Hill  | 1204   |
      | Lantern Rock |        |
    And activity 101 reached the summits:
      | name        | height |
      | Kettle Hill | 1204   |
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      ⛰️ Kettle Hill (1,204 m)
      🚴 2027: ➡️ 40 km • ⬆️ 300 m • ⛰️ 2
      """

  Scenario: The new towns are named, and all of the year counted
    Given the hub has the "cycling" activity 90 "Lakeside Cycling" started "2026-12-31 08:00"
    And activity 90 was in the towns "Riverton"
    And the hub has the "hiking" activity 91 "Riverton Hiking" started "2027-01-01 07:00"
    And activity 91 was in the towns "Cedar Falls"
    And the hub has the "road_biking" activity 92 "Riverton Cycling" started "2027-01-01 10:00"
    And activity 92 was in the towns "Birch Hollow"
    And activity 101 reached the summits:
      | name        | height |
      | Kettle Hill | 1204   |
    And activity 101 was in the towns "Riverton, Maple Grove, Birch Hollow, Copper Creek"
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      ⛰️ Kettle Hill (1,204 m) 🆕
      🏘️ 🆕 Maple Grove • Copper Creek
      🚴 2027: ➡️ 40 km • ⬆️ 300 m • ⛰️ 1 • 🏘️ 4
      """

  Scenario: Without a new town, only their number
    Given the hub has the "cycling" activity 90 "Lakeside Cycling" started "2026-12-31 08:00"
    And activity 90 was in the towns "Riverton"
    And activity 101 was in the towns "Riverton"
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🚴 2027: ➡️ 20 km • ⬆️ 150 m • 🏘️ 1
      """

  Scenario: Many new towns are cut short
    Given activity 101 was in the towns "Aa, Bb, Cc, Dd, Ee, Ff, Gg, Hh, Ii, Jj, Kk"
    When the names owed are sent
    Then Strava has activity 101 described as:
      """
      🏘️ 🆕 Aa • Bb • Cc • Dd • Ee • Ff • Gg • Hh • +3 more
      🚴 2027: ➡️ 20 km • ⬆️ 150 m • 🏘️ 11
      """

  Scenario: The lines wait until every earlier activity was looked up
    Given the hub has the "cycling" activity 90 "Lakeside Cycling" started "2026-12-31 08:00"
    And activity 90 was in the towns "Riverton"
    And activity 101 was in the towns "Riverton, Lakeside"
    And activity 90 was not looked up yet
    When the names owed are sent
    Then Strava has not been sent activity 101
    When activity 90 is looked up
    And it is 15 minutes later and the names owed are sent
    Then Strava has activity 101 described as:
      """
      🏘️ 🆕 Lakeside
      🚴 2027: ➡️ 20 km • ⬆️ 150 m • 🏘️ 2
      """

  Scenario: No answer about the places takes nothing off Strava
    Given activity 101 had 7 °C
    And activity 101 was in the towns "Riverton"
    And the names owed are sent
    When nobody can say which places were reached
    And it is 15 minutes later and the names owed are sent
    Then Strava was sent activity 101 once
    When the places are known again
    And it is 15 minutes later and the names owed are sent
    Then Strava was sent activity 101 once

  Scenario: A name does not wait for the places, and keeps the lines that are there
    Given activity 101 had 7 °C
    And activity 101 was in the towns "Riverton"
    And the names owed are sent
    When nobody can say which places were reached
    And the owner renamed activity 101 in the hub to "Coffee ride" with the description "With Alex."
    And it is 15 minutes later and the names owed are sent
    Then Strava has activity 101 named "Coffee ride"
    And Strava has activity 101 described as:
      """
      With Alex.

      🏘️ 🆕 Riverton
      🚴 2027: ➡️ 20 km • ⬆️ 150 m • 🏘️ 1
      🌡️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h
      """

  Scenario: Lines that were not known when the name was sent follow later
    Given nobody can say which places were reached
    And activity 101 was in the towns "Riverton"
    And the owner renamed activity 101 in the hub to "Coffee ride"
    When the names owed are sent
    Then Strava has activity 101 named "Coffee ride"
    And Strava's description of activity 101 was left alone
    When the places are known again
    And it is 15 minutes later and the names owed are sent
    Then Strava has activity 101 described as:
      """
      🏘️ 🆕 Riverton
      🚴 2027: ➡️ 20 km • ⬆️ 150 m • 🏘️ 1
      """

  Scenario: Walks, hikes and runs together
    Given the hub has the "running" activity 90 "Riverton Running" started "2027-01-01 07:00"
    And the hub has the "hiking" activity 102 "Riverton Hiking" started "2027-01-02 09:00"
    When the names owed are sent
    Then Strava has activity 102 described as:
      """
      🦶 2027: ➡️ 40 km • ⬆️ 300 m
      """

  Scenario: Swims have the distance alone
    Given the hub has the "lap_swimming" activity 102 "Pool Swim" started "2027-01-02 09:00" of 1500 meters without climbing
    When the names owed are sent
    Then Strava has activity 102 described as:
      """
      🏊 2027: ➡️ 1.5 km
      """

  Scenario: A virtual ride has no line
    Given the hub has the "virtual_ride" activity 102 "Virtual Cycling" started "2027-01-02 09:00"
    When the names owed are sent
    Then Strava has not been sent activity 102

  Scenario: An import leaves out the hub's summits and towns, not the summits of another app
    Given the Strava export "activities/export.zip" has "Coffee ride" started "2027-01-02 08:00" described as:
      """
      With Alex.
      ⛰️ Kettle Hill (437 m) | 🌐 summits.example.com

      🚴 2027: ➡️ 1,234 km • ⬆️ 12,345 m
      🚴 2027: ➡️ 1,234 km • ⬆️ 12,345 m • ⛰️ 12
      🏊 2027: ➡️ 3.5 km
      🚴 2027: ➡️ 1,234 km • ⬆️ 12,345 m • ⛰️ 12 • 🏘️ 1,120
      🏘️ 🆕 Riverton • Lakeside • +19 more
      ⛰️ Lantern Rock 🆕 • ⛰️ Kettle Hill (1,204 m)
      """
    When the owner imports the Strava export "activities/export.zip"
    Then activity 101 is described as:
      """
      With Alex.
      ⛰️ Kettle Hill (437 m) | 🌐 summits.example.com
      """
