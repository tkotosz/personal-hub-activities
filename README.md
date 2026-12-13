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

Settings, in `/opt/services/activities/.env` on the server:

- `APP_SECRET` (written by the first deploy; it also encrypts the Garmin key and the Strava
  and Ride with GPS tokens, so changing it means entering the key and connecting them again),
  `FILES_URL=http://files:8080` (written by the first deploy), and `DATABASE_URL`,
  `MESSAGE_BROKER_URL`, `SERVICE_TOKEN` (written by the platform's `bin/add-service`).
- Optional, added by hand for renames: `STRAVA_CLIENT_ID` / `STRAVA_CLIENT_SECRET` and
  `RIDEWITHGPS_CLIENT_ID` / `RIDEWITHGPS_CLIENT_SECRET` (see the sections below); then
  `docker compose up -d` in `/opt/services/activities`.
- Before the first deploy the platform must run files (activities keeps its activity files there).

## Connecting Garmin

In the admin app (Activities → Garmin): the Personal API key, created in Garmin Connect, and
when it expires. Or on the console: `bin/console activities:set-garmin-key --expires-at=<date>`
with the key on standard input.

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
the trip found when a name is sent. A known id is renamed directly (no search). For an export
imported before the hub kept these ids:

```sh
docker compose exec activities bin/console activities:backfill-strava-ids activities/<export>.zip
```

It changes nothing but the ids, prints counts only, and can be run again.

Activities with no Strava or Ride with GPS id and no name owed there (new ones, or ones only on
Garmin) are looked up by start time without renaming anything: 10 minutes after a sync that
added activities, and every hour, at most 20 per target a run, newest first (well under
Strava's read limits of 100 requests in 15 minutes and 1,000 a day). A lookup that found nothing
is tried again after an hour for an activity from the last three days (Garmin uploads with a
delay), after a week for an older one (`link_lookups`).

## Search

Every activity is findable through the platform's search service (personal-hub
`contract/search.md`): each change to an activity sends its search document
(`activities.searchDocument.updated`: the name as the title, the description and sport as the
text, the start as the date, `/activities/<id>` as the link; `SearchedActivities` wraps the store),
a merged-away duplicate sends `activities.searchDocument.deleted`. When search asks
(`search.reindex.requested`, taken from the `activities` queue by the worker's `search` transport),
every activity's document is sent again, at most 200 a second, then
`activities.searchReindex.completed`.

## Connecting Strava (renames)

Strava allows one API app per account, and the owner's account has one: the Wornways app. Its
sign-ins for Wornways ask only to read; only this hub's connection asks for `activity:write`
(and `activity:read_all`, to find "Only Me" activities too).

1. Put the app's client id and secret (strava.com → Settings → My API Application) into this
   service's `.env` on the server (`/opt/services/activities/.env`): `STRAVA_CLIENT_ID`,
   `STRAVA_CLIENT_SECRET`; then `docker compose up -d` there. They are never copied from the
   Wornways repository's secret files.
2. `docker compose exec activities bin/console activities:connect-strava` on the server (or
   locally next to the local platform).
3. Open the address it prints, in a browser logged in to Strava, keep both permissions ticked,
   approve. Strava sends the browser to `http://localhost/strava-callback?...`, a page that does
   not load: copy that whole address and paste it into the command. (Strava always accepts
   `localhost`, so the app's callback domain stays the Wornways one.)

The tokens are kept encrypted (with `APP_SECRET`); the access token is renewed by itself.
Disconnect from the admin app or with the `disconnectTitleTarget` mutation.

## Connecting Ride with GPS (renames)

1. On https://ridewithgps.com/api/api_clients, create an API client for this hub, with the
   redirect URI `https://admin.<domain>/ridewithgps/callback` (and
   `https://admin.localhost/ridewithgps/callback` to try it locally).
2. Put its OAuth client id and secret into this service's `.env`: `RIDEWITHGPS_CLIENT_ID`,
   `RIDEWITHGPS_CLIENT_SECRET`; `docker compose up -d`.
3. In the admin app: Activities → Ride with GPS → Connect, and authorize.
