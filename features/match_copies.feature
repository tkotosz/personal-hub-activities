Feature: Linking Ride with GPS trips to the hub's activities
  Ride with GPS's trip list has no date filter and no order, so it is read whole every hour and its
  trips are matched to the hub's activities by start time: a trip and an activity that started
  within ten minutes of each other, the closest first, each trip and each activity used once. A
  trip departs up to a few minutes after Garmin's start. Only trips no activity holds yet, and
  activities with no trip yet, are matched. Virtual rides are never on Ride with GPS. Each new link
  owes the activity's name there, so the hub's name lands on the trip. A list that could not be read
  whole links nothing.

  Background:
    Given it is "2026-12-14 12:00" now

  Scenario: A trip is linked to its activity, and the hub's name is owed there
    Given the hub has activity 101 "Morning ride" started "2026-12-14 08:00"
    And Ride with GPS has trip "77" departed "2026-12-14 08:04:41"
    When the trips are matched
    Then activity 101's Ride with GPS id is "77"
    And activity 101's name is owed to Ride with GPS only
    When the names owed are sent
    Then Ride with GPS has activity 101 named "Morning ride"
    And activity 101's name is owed nowhere

  Scenario: The closest pairs are taken first, and nothing is used twice
    Given the hub has activity 101 "Out" started "2026-12-14 08:00"
    And the hub has activity 102 "Back" started "2026-12-14 08:12"
    And Ride with GPS has trip "77" departed "2026-12-14 08:09"
    And Ride with GPS has trip "78" departed "2026-12-14 08:01"
    When the trips are matched
    Then activity 101's Ride with GPS id is "78"
    And activity 102's Ride with GPS id is "77"

  Scenario: One trip near two activities goes to the closer one
    Given the hub has activity 101 "Out" started "2026-12-14 08:00"
    And the hub has activity 102 "Back" started "2026-12-14 08:08"
    And Ride with GPS has trip "77" departed "2026-12-14 08:05"
    When the trips are matched
    Then activity 102's Ride with GPS id is "77"
    And activity 101 has no Ride with GPS id

  Scenario: A trip more than ten minutes from every activity is not linked
    Given the hub has activity 101 "Morning ride" started "2026-12-14 08:00"
    And Ride with GPS has trip "77" departed "2026-12-14 08:10:01"
    When the trips are matched
    Then activity 101 has no Ride with GPS id

  Scenario: A trip another activity holds is not given to a second one
    Given the hub has activity 101 "Morning ride" started "2026-12-14 08:00"
    And the hub has activity 102 "Second recording" started "2026-12-14 08:02"
    And activity 101 is linked to Ride with GPS trip "77"
    When the trips are matched
    Then activity 102 has no Ride with GPS id
    And activity 101's Ride with GPS id is "77"

  Scenario: An activity already linked keeps its trip
    Given the hub has activity 101 "Morning ride" started "2026-12-14 08:00"
    And activity 101 is linked to Ride with GPS trip "76"
    And Ride with GPS has trip "77" departed "2026-12-14 08:00"
    When the trips are matched
    Then activity 101's Ride with GPS id is "76"
    And activity 101's name is owed nowhere

  Scenario: A virtual ride is never linked
    Given the hub has the "virtual_ride" activity 101 "Virtual Ride" started "2026-12-14 08:00"
    And Ride with GPS has trip "77" departed "2026-12-14 08:00"
    When the trips are matched
    Then activity 101 has no Ride with GPS id
    And activity 101's name is owed nowhere

  Scenario: A list that cannot be read whole links nothing
    Given the hub has activity 101 "Morning ride" started "2026-12-14 08:00"
    And Ride with GPS has trip "77" departed "2026-12-14 08:00"
    And Ride with GPS's trip list cannot be read whole
    When the trips are matched
    Then activity 101 has no Ride with GPS id
    And activity 101's name is owed nowhere

  Scenario: Not connected: nothing is linked
    Given the hub has activity 101 "Morning ride" started "2026-12-14 08:00"
    And Ride with GPS has trip "77" departed "2026-12-14 08:00"
    And Ride with GPS is not connected
    When the trips are matched
    Then activity 101 has no Ride with GPS id
