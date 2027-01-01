# activities

personal-hub's service for the owner's activities: synced from Garmin (Personal API key), kept
with their original files in the hub's files (FIT; GPX or TCX for some from a Strava export),
named once anywhere (Garmin Connect, the admin app, Claude) and kept the same on Strava and Ride
with GPS; a GraphQL subgraph with lists, totals and tracks.

See `AGENTS.md` for how it is built and tested.

## The image

`tkotosz/personal-hub-activities:X.Y.Z`, published by the release `vX.Y.Z` (`release.yml`; the repository secret
`DOCKERHUB_TOKEN`, a Docker Hub token with Read & Write) once the checks passed. Dependabot's grouped
updates merge on their own once CI passes. HTTP on port 8080: `/graphql/admin`, `/graphql/public`,
`/mcp-tools/admin.graphql`, `/connections.yaml`, `/health`, `/metrics`.

| Setting | What it is |
| --- | --- |
| `APP_SECRET` | Symfony's secret, any random string |
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_DSN` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f/events` |
| `MESSAGE_BROKER_HOST` | The broker's host name |
| `SERVICE_TOKEN` | Its identity towards files, connections and explore |
| `FILES_URL` | The hub's files, which keep the original files; empty: `FILES_LOCAL_DIR` |
| `FILES_LOCAL_DIR` | A local folder for the original files, used without `FILES_URL` |
| `CONNECTIONS_URL` | The hub's connections, which keep the outside credentials |
| `ACTIVITIES_CACHE_DIR` | Copies of files read or written; may be emptied at any time |
| `PEAK_COUNTRIES` | The countries whose peaks and towns are read from OpenStreetMap, ISO codes (`HU,AT`); empty: no summits and no towns |
| `EXPLORE_URL` | The hub's service explore, which says which summits and towns an activity reached; empty: `http://explore:8080/graphql/admin` |
| `OVERPASS_URL` | The Overpass API server asked for them; empty: overpass-api.de |
| `STRAVA_LINES_FROM` | Activities that started then or later get the hub's lines on Strava, a date such as `2027-01-01T00:00:00+01:00`; empty: none do |
| `OPEN_METEO_URL` | The source of past weather; empty: Open-Meteo |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
| --- | --- |
| (the image's own) | The HTTP server |
| `sh -c 'bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration && bin/console messenger:setup-transports events && bin/console messenger:setup-transports search'` | Once before each new version starts: migrations, the exchange and the queue |
| `bin/console messenger:consume outbox jobs search scheduler_activities --no-interaction` | Always running: the events, the jobs, the hourly sync, the night's work |

It writes to `/tmp`, `/cache` and `/data/files`, the folders for the cache and the local files. To run a checkout on a local
personal-hub: `make dev service=activities` there.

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

## What the sync takes from Garmin

Every hour: new activities with their files, names and descriptions changed in the last 14 days, and climbing that
changed, or that it was virtual, at any age. A device that measured no heights gives an activity 0 meters: set its elevation source to the
digital elevation model in Garmin Connect (the activity's gear menu), and the next sync brings the climbing.

A name or description that changed, in Garmin Connect or in the hub, is sent to Strava and Ride with GPS as soon as the
hub has it. Every 15 minutes the worker sends what is still owed: new activities, and what could not be sent before.
A name changed on Strava or Ride with GPS afterwards is not noticed: `resendActivityName(id)` sends the hub's again.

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

### Sports

An activity's sport is Garmin's type key (`running`, `hiking`, `virtual_ride`, …), except that every ride outdoors is
`cycling`, whatever kind of ride Garmin calls it (`road_biking`, `gravel_cycling`, …; `Sport`).

**Whatever was virtual has a sport that begins with `virtual_`** (`Sport::isVirtual()`), and the owner was not where its
track is: no summits, no towns, no weather, and nothing of it on the owner's site. The hub's service explore goes by the same
prefix. From a Strava export it is one when Strava's type begins with "Virtual" (`Virtual Run`: `virtual_run`), though its file
says running, or when the FIT file's session says so. When Garmin lists an activity the hub has as a virtual one, at any age, the
hub takes that sport over, forgets the summits, towns and weather found for it before, and makes the routes on the site anew; any
other sport of Garmin's leaves the hub's alone.

### Matching, and two one-time repairs

An activity from an export is the same as one the hub has when it starts within two minutes of
it; for a Strava export line, the start comes from its file (FIT, GPX or TCX; Strava's "Activity
Date" can be minutes off on long activities), and the sport is not compared (Strava and Garmin
name sports differently). A name taken from a Strava export is owed to Ride with GPS only: Strava has it.

Imports before 2026-12-13 matched on Strava's date and owed Strava too. Once, where it
runs (both are safe to repeat and print counts only):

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

## Summits

The hub finds the named peaks and passes an activity reached: those its track came within 70 meters of, or within 100
when the height recorded there is at most 10 meters from the summit's (`Summits`): the map's point is often a few steps
from where the way ends, and a road passing below a top is much lower.
No line is drawn over a pause in the recording (two points more than 200 meters and two minutes apart), nor over more
than a kilometer. Virtual activities and skiing on slopes are left out.

- **The peaks** come from OpenStreetMap, through a public Overpass API server, for the countries of `PEAK_COUNTRIES`:
  each read whole, and again after 30 days. Only the country's code is sent. The server is often busy: it is then
  asked again after 15 seconds, doubled up to 5 times, and by the next hourly run. Without the setting there are no
  summits.
- **The activities** are checked in batches of 25: after a sync that added some, every hour, and all of the history after
  a country was added. One is checked again when a peak in its area was added or moved. A visit to a peak the map no
  longer has stays.
- `peaks(country)` gives every peak of a country, with those still to reach; one on a border is in both countries. The map has some summits twice: the second
  entry of a reached one is left out, or it could never be reached.
- **On its way out,** as the towns below: the explore service finds the summits too, answers `summits`, `peaks`,
  `summitsStatus` and `Activity.summits` in place of this one, and gives them to the lines on Strava. This stays until
  both were compared for some time.

The data is under the ODbL: whoever shows it names "© OpenStreetMap contributors".

## Towns

The hub collects the towns and villages an activity reached: its track came within a kilometer of their center, inside
the official border (`TownsEntered`). Where it only crossed the border, through fields or an outlying village, the town
is kept as passed, not collected. A town is a place with a local government of its own. Pauses in the
recording, virtual activities and skiing are left out as with the summits.

- **The towns** come from the same Overpass API server as the peaks, for the same countries, each read whole and again
  after 30 days. How a town is marked on the map differs by country: mostly `admin_level=8`, the others are in
  `OverpassTowns`. Look there first when a new country gives too few or too many.
- **Their centers** are the point the map names in the border's relation (`admin_centre`, else `label`). Where it names
  none, the settlement inside the border with the town's name, else the largest one; without any, the border is enough.
- **The borders** of a large country are hundreds of megabytes, so the answer is read as it comes, one town at a time.
  They are kept simplified to 10 meters. Each line is simplified before the borders are joined, so neighbors keep the
  same border between them.
- **The activities** are checked in batches of 25 like the summits, but not before the towns of every country are known.
  One is checked again when a town in its area was added, or its border or center changed. A visit to a town the map no longer has
  stays.
- **On its way out:** the explore service finds the towns of an activity too, gives them to the gateway in place of
  `Activity.towns` here, and to the lines on Strava. This stays until both were compared for some time.

## Where activities started and ended, and their routes

Read once from each activity's original file, soon after it comes in (the history batch by batch), so a list of all the
activities can say it without reading their files.

- **The start and the end**: `Activity.ends`. Null for activities without positions.
- **The route** (`Route`): the recorded places as lines, made simpler so that none is more than 10 meters off, and cut at the
  pauses in the recording as with the summits. Every sport has one, virtual rides too: whoever draws them picks the sports.
  It is kept as Google's encoded polylines (5 decimals), as the API gives it. `Activity.route` is that of one activity.
- **When it was over** (`ActivityOverview.endedAt`): the last thing its file recorded. Garmin's duration, which the hub keeps,
  stands still at a pause, so the start and the duration give a time that is too early. Null until the file was read for it.
- **All activities at once** (`activityOverview`): every activity with its numbers, ends and route in one answer, so that a client
  lists, filters and draws them on the device. The routes are most of its size and are read only when `route` is asked for. A
  `route` is null until the file was read, and empty when there is nothing to draw.

## On the owner's site

The owner can show every way they went on the map of their site, for anyone to see: `showSiteRoutes(isShown)`, off at
first. `publicRoutes` of the public subgraph (`schema/public.graphql`) gives the lines, and nothing else of this service
can be asked there.

- **One stored row** (table `site_routes`) holds the switch and the lines, and the public API only returns it (`SiteRoutes`).
  Turned off, the lines are deleted in the same transaction; the table takes none while the switch is off.
- **The lines** (`SiteLines`) are the hub's own routes, simplified again to 50 meters, with 4 decimals, cut where those are cut. They are
  sorted by their own text, so nothing says what they were, when, or which belong together.
- **Not on it:** virtual activities ("Sports" above), activities the owner keeps off, whatever ended less than 24 hours ago (its real end, with
  the pauses; while that is not known yet, it stays off), and lines that never leave one place.
- **`keepActivityOffSite(id, isOff)`** keeps an activity off, or puts it back; `isOffSite` on an activity and in the overview says
  so, for the other services that show something of it on the site. It changes nothing else and sends nothing to Strava or Ride
  with GPS. An activity merged into another one passes its choice on to it.
- **Made anew** every night at 2:30 UTC, and at once, in the same transaction, when the owner turns it on, keeps an
  activity off or puts it back, when an activity is merged away, or when Garmin says that one was virtual. A new activity comes with the first night after its 24
  hours. The row is written only when the lines are others: `siteRoutes.renewedAt` says when that was.
- Changes wait for each other on that row (`SiteRoutes::lock()`): otherwise the night's work, begun before the owner kept an
  activity off, could write its line back.
- The metric `activities_site_routes_bytes` is the size of the lines, uncompressed, which every visitor loads.

## Weather

Each activity gets the weather it had, once: the sky, temperature, feels like, wind and the strongest gust. It is asked
for where the owner was at the start, every half an hour and at the end, at most 12 times, and made into averages.
Virtual activities and those without positions have none.

- **The sky** (`Sky`) is rain or snow when it fell at any of these points, otherwise the most common one. Under 0.2 mm of
  rain in an hour (0.1 of snow) counts as overcast: the model tells of rain also when next to nothing fell.
- **The source** is Open-Meteo's Historical Forecast API, free for private use up to 10,000 places a day, with data since
  2017. It is sent the places, rounded to about a kilometer, and the days.
- **When:** right after a sync that added activities, and every hour; a history goes in batches of 10 a minute. When
  Open-Meteo does not answer, that activity is tried again an hour later and the next batch goes on with the others.
  It gets 75 seconds, as days it has not read lately can take it more than 40.
- `Activity.weather` shows it. The data is under CC BY 4.0: whoever shows it names "Weather data by Open-Meteo.com".

## The hub's own lines on Strava

Below the owner's description the hub can add lines of its own (`HubLines`): the summits, the new towns, the totals of
the year and the weather. They go to Strava only, and the hub's description stays the owner's text.

- **The summits** (`SummitLine`): `⛰️ Kettle Hill (1,204 m) 🆕 • ⛰️ Lantern Rock`, in the order they were reached; 🆕 is
  one no earlier activity reached.
- **The new towns** (`TownLine`): `🏘️ 🆕 Riverton • Lakeside`, those no earlier activity reached, at most 8 and then
  `+19 more`. No line without one.
- **Which summits and towns** an activity reached says the hub's service explore (`ExplorePlaces`).
- **No answer is not "none".** While explore does not answer, looks everything up again, or has not looked up the
  activity or an earlier one, no line is compared and what stands on Strava stays. A name that is sent meanwhile takes
  the lines last sent along.
- **The year so far** (`YearLine`), up to and with the activity: the distance, the climbing and the number of different
  summits and towns, `🚴 2027: ➡️ 1,234 km • ⬆️ 12,345 m • ⛰️ 12 • 🏘️ 120` for rides, `🦶 …` for walks, hikes and runs,
  `🏊 …` for swims. Virtual rides count in the rides, as in Strava's own totals, but have no line themselves.
- **The weather** (`WeatherLine`): `🌧️ 7 °C (feels like 4 °C) • 💨 13 km/h NW, gusts 30 km/h`. The sign is the sky; 🌡️
  when it is not known.

- **Off** until `STRAVA_LINES_FROM` is set. Strava takes a whole description, never an addition, so set it to the day on
  which no other app writes there any more; activities from before keep what they have.
- **A text typed on Strava** is not known here and is replaced: write descriptions in Garmin Connect or in the hub.
- A name does not wait for the lines. Lines that come later, change or go away are sent with the next pushes, for
  activities of the last 30 days.
- An import of a Strava export leaves these lines out of the descriptions.
- **One more line:** a class with `HubLine`, added to `HubLines` in `config/services.yaml`, in the order they are written.

## Search

Every activity is findable through the platform's search service (personal-hub
`contract/search.md`): each change to an activity sends its search document
(`activities.searchDocument.updated`: the name as the title, the description and sport as the
text, the start as the date, `/activities/<id>` as the link; `SearchedActivities` wraps the store),
a merged-away duplicate sends `activities.searchDocument.deleted`. When search asks
(`search.reindex.requested`, taken from the `activities` queue by the worker's `search` transport),
every activity's document is sent again, at most 200 a second, then
`activities.searchReindex.completed`.

