Feature: Keeping the peaks of the map
  The hub keeps the named peaks and passes of the owner's countries, Hungary and Austria here, to find
  the summits an activity reached without telling anybody where the owner was.

  Rules:
  - A country is read whole, and again after 30 days.
  - The map is often busy. The run stops then, keeps what it has, and the next one asks again.
  - A list less than half as long as the last one is not believed.

  Background:
    Given it is "2026-12-12 12:00" now
    And the map has the peak "Kettle Hill" at 47.5000, 19.0000
    And the map has the peak "Lantern Rock" at 47.5100, 19.0000
    And the map has the Austrian peak "Gander Spitze" at 47.2000, 13.0000

  Scenario: Every country is read once, and again after 30 days
    When the peaks are refreshed
    Then the map was asked for "HU, AT"
    And the hub knows 2 peaks of "HU" and 1 of "AT"
    When it is 29 days later
    And the peaks are refreshed
    Then the map was asked for "HU, AT"
    When it is 2 days later
    And the peaks are refreshed
    Then the map was asked for "HU, AT, HU, AT"

  Scenario: A busy map
    Given the map is busy
    When the peaks are refreshed
    Then the map was asked for "HU"
    And the refresh is worth another try soon
    When the map answers again
    And the peaks are refreshed
    Then the hub knows 2 peaks of "HU" and 1 of "AT"

  Scenario: A list cut short is not believed
    Given the map has the peak "Copper Knoll" at 47.4960, 19.0000
    And the peaks are refreshed
    When it is 31 days later
    And the map loses the peak "Kettle Hill"
    And the map loses the peak "Lantern Rock"
    And the peaks are refreshed
    Then the refresh stopped early
    And the hub knows 3 peaks of "HU" and 1 of "AT"
