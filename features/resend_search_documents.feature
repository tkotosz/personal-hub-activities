Feature: Send the search documents again
  The platform's search service asks every service, or some, to send their search documents again
  (personal-hub contract/search.md, "Reindexing"): when its index was emptied, or when the owner
  asks. Activities sends every activity's document, then its answer with how many. A request that
  does not name activities is not ours.

  Background:
    Given the hub has activity 101 "Budapest Cycling" started "2026-12-10 08:00"
    And the hub has activity 102 "Evening run" started "2026-12-11 18:00"

  Scenario: Every activity is sent again, then the answer
    When the search service asks every service to send its documents again
    Then the hub sent the search documents of 2 activities
    And then answered the reindex with a count of 2

  Scenario: A request naming activities is ours
    When the search service asks "files" and "activities" to send their documents again
    Then the hub sent the search documents of 2 activities

  Scenario: A request for other services is not ours
    When the search service asks "files" to send its documents again
    Then the hub sent nothing to the search service
