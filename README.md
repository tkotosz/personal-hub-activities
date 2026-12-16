# activities

personal-hub's service for the owner's activities: synced from Garmin (Personal API key), kept
with their original files in the hub's files (FIT; GPX or TCX for some from a Strava export),
named once anywhere (Garmin Connect, the admin app, Claude) and kept the same on Strava and Ride
with GPS; a GraphQL subgraph with lists, totals and tracks.

See `AGENTS.md` for how it is built and tested.

## Running it next to the platform

`make up` (with personal-hub running beside this repository, or `PLATFORM_DIR=…`): creates `.env`
(an app secret; the database, broker user and `SERVICE_TOKEN` from the platform's
`bin/add-service`), builds and starts the service, and composes the gateways' schemas. The files
service must run too (`FILES_URL`, default `http://files:8080`); with `FILES_URL` empty the
original files go to a local folder instead.

## CI and the image

GitHub Actions runs `make check`'s steps on every pull request and push to `main` (`ci.yml`), and
publishes `tkotosz/personal-hub-activities:<commit>` (and `:latest`) to Docker Hub on every push
to `main` (`image.yml`; the repository secret `DOCKERHUB_TOKEN`, a Docker Hub token with Read &
Write). Dependabot's grouped updates merge on their own once CI passes.


## Deploying

`make deploy` deploys the latest commit on GitHub's `main` to the server, as hello does: it waits
for that commit's image on Docker Hub (and starts the image build when the commit has none, as
after a Dependabot auto-merge, which starts no workflow), creates the service's database, broker
user and service token on the first deploy (`bin/add-service`), copies `compose.yaml` to
`/opt/services/activities/`, starts it on the platform's network and composes the gateways' schemas.
It reads the server's address and the deploy key from personal-hub's `.env.production`
(`PLATFORM_DIR`, default `../personal-hub`) and needs `gh` logged in. `DRY_RUN=1 bin/deploy`
prints what would run on the server instead.
Before anything changes on the server, personal-hub's `bin/schema-check` has the schema registry
check the commit's `schema/` and `mcp-tools/` files against the live APIs, and a refusal (a breaking
change, or one that breaks a tool or a public operation) stops the deploy; `ACCEPT_BREAKING=1 make
deploy` lets breaking changes through on purpose.

Settings, in `/opt/services/activities/.env` on the server:

- `APP_SECRET` and `FILES_URL=http://files:8080` (written by the first deploy), and
  `DATABASE_URL`, `MESSAGE_BROKER_URL`, `SERVICE_TOKEN` (written by the platform's
  `bin/add-service`). No outside credential: those come from the platform's connections service.
- Before the first deploy the platform must run files (activities keeps its activity files there).

## Connecting Garmin, Strava and Ride with GPS

All three come from personal-hub's connections service (its `contract/connections.md`):
`public/connections.yaml` says what activities needs and how to reach each, and the owner, on the
admin app's Connections screen,

- enters the Garmin Personal API key (created in Garmin Connect) with its expiry date; connections
  reminds the owner 14 and 2 days before it expires;
- enters each app's client (Strava: the owner's one API app, the Wornways app; Ride with GPS: the
  hub's own API client, https://ridewithgps.com/api/api_clients), whose redirect address is
  `https://admin.<domain>/connections/callback`, connects, and grants the connections to
  activities. Strava needs `activity:read_all` (to find "Only Me" activities too) and
  `activity:write`.

activities keeps none of them: it asks connections when it calls (the SDK's `Connections`, kept
in memory for at most 5 minutes). Without a key or a token the sync and the names owed wait.

## The history

The sync downloads at most 50 new activities a run. While Garmin still has more, the worker runs
it again after a few seconds instead of at the next hourly run, so a history of hundreds of
activities comes in within half an hour. Faster, from the owner's own exports (upload them in
the admin app's Files, folder `activities`, then on the Activities screen, or with the tools):

1. **Garmin export** (Garmin account → Data management → Export your data): every activity the
   hub does not have yet, with its FIT file, at once (`importGarminExport`,
   `bin/console activities:import-garmin-export <path>`). The export's FIT files are matched to
   its activity list by start time.
2. **Strava export** (Strava → Settings → My account → Download your data; the ZIP without media
   is enough): the names given on Strava, for the activities that still have Garmin's name, and
   the activities recorded elsewhere (`importStravaExport`).

Either order works: the sync, the two imports and the start-time match (two recordings within
two minutes are one activity) keep every activity once.

### Matching, and two one-time repairs

An activity from an export is the same as one the hub has when it starts within two minutes of
it; for a Strava export line, the start comes from its file (FIT, GPX or TCX; Strava's "Activity
Date" can be minutes off on long activities), and the sport is not compared (Strava and Garmin
name sports differently). A name taken from a Strava export is owed to Ride with GPS only: Strava has it.

Imports before 2026-12-13 matched on Strava's date and owed Strava too. Once, in
`/opt/services/activities` (both are safe to repeat and print counts only):

```sh
docker compose exec activities bin/console activities:merge-duplicates
docker compose exec activities bin/console activities:forget-export-pushes activities/strava_export_no_media.zip
```

The first merges the activities an export added a second time into their Garmin twins (the
twin takes the export's name while it still has Garmin's; the duplicate and its file go); the
second drops the Strava pushes owed for names that came from that export.

## Links to Garmin Connect, Strava and Ride with GPS

Every activity carries `links { garmin strava ridewithgps }` (GraphQL, and Claude's
`activities_get` / `activities_list`): Garmin's from the sync; Strava's activity id from the
owner's Strava export and from the copy found when a name is sent; Ride with GPS's trip id from
matching its trip list (below). A known id is renamed directly (no search). For an export
imported before the hub kept these ids:

```sh
docker compose exec activities bin/console activities:backfill-strava-ids activities/<export>.zip
```

It changes nothing but the ids, prints counts only, and can be run again.

Activities with no Strava id and no name owed there (new ones, or ones only on Garmin) are looked
up on Strava by start time without renaming anything: 10 minutes after a sync that added
activities, and every hour, at most 20 a run, newest first (well under Strava's read limits of
100 requests in 15 minutes and 1,000 a day). A lookup that found nothing is tried again after an
hour for an activity from the last three days (Garmin uploads with a delay), after a week for an
older one, and not after ten days (`link_lookups`).

Ride with GPS's trip list has no date filter and no order, so at the same times it is read whole
(200 trips a page, one request a second) and matched to the activities with no trip yet: a trip
and an activity that started within ten minutes of each other, closest first, each used once.
Virtual rides are left out (Garmin does not upload them there). Each new link owes the
activity's name there, so the hub's name lands on the trip. A list that could not be read whole
links nothing. A renamed trip that is gone there (404) loses its link.

## Search

Every activity is findable through the platform's search service (personal-hub
`contract/search.md`): each change to an activity sends its search document
(`activities.searchDocument.updated`: the name as the title, the description and sport as the
text, the start as the date, `/activities/<id>` as the link; `SearchedActivities` wraps the store),
a merged-away duplicate sends `activities.searchDocument.deleted`. When search asks
(`search.reindex.requested`, taken from the `activities` queue by the worker's `search` transport),
every activity's document is sent again, at most 200 a second, then
`activities.searchReindex.completed`.

