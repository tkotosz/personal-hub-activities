Feature: Activity totals
  Count, distance, time and climbing of the owner's activities, by year, month, week or sport: for
  questions like "how many kilometers did I ride this year".

  Background:
    Given the hub has these activities:
      | garmin id | sport   | started          | km | hours | climb |
      | 1         | cycling | 2025-12-30 08:00 | 40 | 2     | 300   |
      | 2         | cycling | 2026-01-03 08:00 | 60 | 3     | 500   |
      | 3         | running | 2026-01-04 08:00 | 10 | 1     | 50    |
      | 4         | cycling | 2026-02-10 08:00 | 25 | 1     | 100   |

  Scenario: By year
    When the owner asks for the totals by year
    Then the totals are:
      | group | activities | km  | hours | climb |
      | 2026  | 3          | 95  | 5     | 650   |
      | 2025  | 1          | 40  | 2     | 300   |

  Scenario: Cycling this year, by month
    When the owner asks for the cycling totals from "2026-01-01" by month
    Then the totals are:
      | group   | activities | km | hours | climb |
      | 2026-02 | 1          | 25 | 1     | 100   |
      | 2026-01 | 1          | 60 | 3     | 500   |
