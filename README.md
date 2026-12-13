# activities

personal-hub's service for the owner's activities: synced from Garmin (Personal API key), kept
with their original FIT files in the hub's files, named once anywhere (Garmin Connect, the admin
app, Claude) and kept the same on Strava and Ride with GPS; a GraphQL subgraph with lists,
totals and tracks.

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
Write). Dependabot's grouped updates merge on their own once CI passes. A deploy script that
takes the image of the deployed commit (as hello's `bin/deploy`) is still to come.

## Connecting Garmin

In the admin app (Activities → Garmin): the Personal API key, created in Garmin Connect, and
when it expires. Or on the console: `bin/console activities:set-garmin-key --expires-at=<date>`
with the key on standard input.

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

## Temporary: tkotosz/personal-hub-flysystem from GitHub

Until `tkotosz/personal-hub-flysystem` is on Packagist, Composer takes its `0.1.0` tag straight
from its GitHub repository (a VCS repository, `repositories` and `extra` in `composer.json`).
Once it is on Packagist: remove those two entries and run
`composer update tkotosz/personal-hub-flysystem`.
