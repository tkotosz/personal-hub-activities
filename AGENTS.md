# AGENTS.md

activities is personal-hub's service for the owner's activities (`tkotosz/personal-hub` is the
platform; its `docs/architecture.md` is the source of truth for the service contract): the one
place that owns them, their records and their original files. It syncs them from Garmin's
Personal API, keeps names and descriptions the same on Strava and Ride with GPS, and answers
GraphQL (an admin subgraph, federated by the platform's gateways). Later functions about
activities go into this service. Built on the hello template, with the layers and tests of the
owner's PHP application guide.

## Commands

`make test`, `make lint` and `make check` need only Docker: they run in their own Compose
project (`compose.test.yaml`: a PostgreSQL of their own, port 58432) apart from the platform.

- `make test`: PHPUnit (unit, ports, contract, end to end) and Behat (application).
- `make lint`: PHPStan (level max, phpat layer rules, Safe) and PHP_CodeSniffer (PSR-12).
- `make check`: both, plus `composer validate` and `composer audit`.
- `make up` / `make stop`: run it next to a running personal-hub (`../personal-hub`, or
  `PLATFORM_DIR`).

## Layout

- `src/Domain/`: the model (activities, names, tracks) and the interfaces of what it needs
  (the store, Garmin, the files, the title targets, events, a transaction).
- `src/Application/<UseCase>/`: SyncActivities, RenameActivity, PushTitles, ImportStravaExport,
  SetGarminKey, ListActivities, ActivityTotals, GetTrack; `Jobs/` the messages the worker runs.
- `src/Infrastructure/`: PostgreSQL (DBAL) and in-memory adapters, Flysystem files with a cache,
  Garmin's Personal API (`HttpGarmin`), the FIT reader, Strava export ZIPs, the encrypted key.
- `src/Presentation/`: `Http/` (GraphQL, health, metrics), `Cli/` (console), `Worker/` (jobs,
  hourly schedule). They do not use each other.
- `schema/admin.graphql`: the subgraph. `features/`: the business rules (Behat).
- `tests/`: `Unit/`, `Application/` (Behat contexts), `Ports/`, `Contract/`, `EndToEnd/`,
  `Architecture/Layers.php`, `Fakes/` (Garmin, title targets, clock, exports).
- `docs/claude-tools.graphql`: the draft tools for gateway-mcp (they go into personal-hub).

## Rules that are easy to break

- No login code: the platform's gateways check the token.
- Read-only towards Garmin. Never read data from Strava's API into the hub (its terms forbid
  exposing it through AI tools): the only Strava call is the rename, after finding the activity
  by start time, keeping nothing read there.
- The original files go through `ActivityFiles` (Flysystem): the storage behind it is the
  container's choice (`config/services.yaml`, "the seam"), a local folder until the hub's files
  service exists.
- Every change others may care about is an event recorded in the change's transaction.
- Real activity data never goes into git; test data is made up (tests/TestFit.php builds FIT
  files).
- Configuration comes from environment variables only; secrets never go into git.
