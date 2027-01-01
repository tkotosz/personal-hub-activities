# AGENTS.md

activities is personal-hub's service for the owner's activities (`tkotosz/personal-hub` is the
platform; its `docs/architecture.md` is the source of truth for the service contract): the one
place that owns them, their records and their original files. It syncs them from Garmin's
Personal API, keeps names and descriptions the same on Strava and Ride with GPS, and answers
GraphQL (an admin and a small public subgraph, federated by the platform's gateways). Later functions about
activities go into this service. Built on the hello template, with the layers and tests of the
owner's PHP application guide.

## Commands

`make test`, `make lint` and `make check` need only Docker: they run in their own Compose
project (`compose.test.yaml`: a PostgreSQL of their own, port 58432) apart from the platform.

- `make test`: PHPUnit (unit, ports, contract, end to end) and Behat (application).
- `make lint`: PHPStan (level max, phpat layer rules, Safe) and PHP_CodeSniffer (PSR-12).
- `make check`: both, plus `composer validate` and `composer audit`.

This repository builds a Docker image and knows nothing of where or how it runs. What the image accepts is
in the README ("The image"): keep it in step with the code. Which version runs, with which settings,
containers, labels and volumes, is decided in personal-hub (`services/activities.yaml`), and so is running this
checkout on the local hub (there: `make dev service=activities`).

**A release** is a GitHub release `vX.Y.Z` on `main` (`gh release create v1.2.3 --generate-notes`): it runs the
checks and publishes `tkotosz/personal-hub-activities:X.Y.Z`, once; the tag is the only version. Its notes say
when a release needs a new setting, container or event label, which then changes in personal-hub with the version.

## Layout

- `src/Domain/`: the model (activities, names, tracks) and the interfaces of what it needs
  (the store, Garmin, the files, the title targets, events, a transaction).
- `src/Application/<UseCase>/`: SyncActivities, RenameActivity, ResendName, PushTitles, FindLinks (Strava),
  MatchCopies (Ride with GPS), ImportStravaExport, ListActivities, ActivityOverview (all of them at once,
  with their routes), ActivityTotals, GetTrack, RefreshPeaks and RefreshTowns
  (OpenStreetMap), FindSummits, ListSummits, FindTowns, ListTowns, FindWeather (Open-Meteo), FindEnds (where
  each started and ended, and its route), HubLines (what the hub adds on Strava), ShowSiteRoutes, KeepActivityOffSite
  and RenewSiteRoutes (the routes on the owner's site); `Jobs/` the messages the worker runs.
- `src/Infrastructure/`: PostgreSQL (DBAL) and in-memory adapters, Flysystem files with a cache
  (`FilesChoice`: the hub's files service, or a local folder), Garmin's Personal API
  (`HttpGarmin`), Strava and Ride with GPS for renames (`StravaApi`, a title target searched by
  start time; `RideWithGpsApi`, one whose whole trip list is matched; each also the owner's
  account), the activity file readers (FIT, GPX, TCX:
  `FileReaderByFormat`), Strava export ZIPs, the outside credentials from the platform's
  connections service (`ConnectionTokens`, `ConnectionsGarminKey`; `public/connections.yaml`).
- `src/Presentation/`: `Http/` (GraphQL, health, metrics), `Cli/` (console), `Worker/` (jobs,
  schedule). They do not use each other.
- `schema/admin.graphql`, `schema/public.graphql`: the subgraphs. `features/`: the business rules (Behat).
- `tests/`: `Unit/`, `Application/` (Behat contexts), `Ports/`, `Contract/`, `EndToEnd/`,
  `Architecture/Layers.php`, `Fakes/` (Garmin, title targets, clock, exports).
- `mcp-tools/admin.graphql`: its tools for Claude, served at `GET /mcp-tools/admin.graphql` (`McpToolsController`; label `personal-hub.mcp-tools`, personal-hub's `contract/mcp-tools.md`).

## Rules that are easy to break

- Where the owner was is not sent out: peaks and towns are asked for by whole country, and which countries is a setting of the
  server, not written in this repository. The one exception is Open-Meteo, for the weather: places rounded to about a
  kilometer, through an HTTP client that logs nothing.
- What is public is only what was made for the owner's site: the public subgraph (`PublicSchema`) reads the stored row of
  `SiteRoutes`, never the activities, and its fields are listed in a test (`PublicGraphQLTest`). Whoever adds a way to
  remove an activity, or changes its sport, makes that row anew in the same transaction (`RenewSiteRoutes`).
- Virtual is what has a sport beginning with `virtual_` (`Sport::isVirtual()`), never a list of sports: the explore service goes
  by the same prefix. Whoever turns a known activity into one runs `TurnedOutVirtual` in the same transaction: what was found
  along its track goes, and its route on the site.
- When an activity was over is `Activity::endedAt()`, kept in `activity_ends`: never its start and its duration, which
  leaves out the pauses. What is public waits 24 hours from there.
- The hub's lines on Strava are joined to the description only when it is sent (`HubLines`), never kept in it: it would
  come back as the owner's text and be added twice.
- An answer the explore service did not give is "not known", never "none" (`ReachedPlaces::known()` is null): lines made
  from it would take summits and towns off Strava.
- No login code: the platform's gateways check the token.
- Read-only towards Garmin. Never read data from Strava's API into the hub (its terms forbid
  exposing it through AI tools): the only Strava call is the rename, after finding the activity
  by start time, keeping nothing read there.
- The original files go through `ActivityFiles` (Flysystem): the hub's files service when
  `FILES_URL` is set (`tkotosz/personal-hub-flysystem`, this service's `SERVICE_TOKEN`; whole
  paths `activities/…`), otherwise a local folder.
- Towards Strava and Ride with GPS only the rename: find the copy by start time (Strava's by a
  search in a time window; Ride with GPS's by matching its whole trip list, `MatchCopies`), set
  name and description (the description only when `HubLines` has one to send), keep nothing read there
  but the copy's id. Virtual rides never go to Ride with GPS (Garmin does not upload them there).
  The adapters are tested against made-up answers only, never the owner's accounts.
- Every change others may care about is an event recorded in the change's transaction.
- Real activity data never goes into git; test data is made up (tests/TestFit.php, TestGpx.php
  and TestTcx.php build the files).
- Configuration comes from environment variables only; secrets never go into git. Outside
  credentials (the Garmin key, Strava and Ride with GPS tokens) are never kept here: they come
  from the connections service, held in memory only, never logged.
