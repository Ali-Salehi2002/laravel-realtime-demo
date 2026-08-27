# اعماق — Abyss

![نمای بازی اعماق](public/images/social-preview-1200x630.webp)

A Persian-first, RTL web implementation of the Abyss board game for private real-time matches of 2–5 players. The application runs the game rules on the server while Laravel Reverb keeps every board synchronized.

## Features

- Complete multiplayer room flow with shareable room codes and persistent seat rejoining
- Server-authoritative court, exploration, monster, Lord ability, location, end-game, and scoring rules
- Real-time board updates with polling and focus-based recovery as fallbacks
- Authenticated live presence with disconnected and reconnected player indicators
- Private hands delivered through seat-specific broadcast channels
- Text chat and optional full-mesh WebRTC voice chat
- Spectator-safe public state and event serialization
- Action history, resource feedback, sound effects, ambient music, and undo voting
- Detailed final score breakdowns and in-room rematches
- Responsive Persian/RTL interface with keyboard and reduced-motion support
- Local-only testing lobby for choosing an exact Lord pool

## Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.2+, Laravel 12, Eloquent |
| Frontend | Vue 3, Inertia 3, Vite 6, Tailwind CSS 4 |
| Real-time | Laravel Reverb, Laravel Echo, Pusher protocol |
| Voice | Browser WebRTC with runtime STUN/TURN configuration |
| Default storage | SQLite with database-backed sessions, cache, and queues |
| Tests | PHPUnit 11 and Node's built-in test runner |

## Local setup

Prerequisites:

- PHP 8.2 or newer with the extensions required by Laravel and SQLite
- Composer 2
- Node.js 20 and npm

Install and configure the application:

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

On Windows PowerShell, replace the copy command with:

```powershell
Copy-Item .env.example .env
```

Create the SQLite file if it does not already exist, then initialize the schema and reference cards:

```bash
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
```

Start the Laravel server, queue listener, Reverb server, and Vite together:

```bash
composer run dev
```

Open `http://127.0.0.1:8000`. To test multiplayer locally, open the room in separate browser profiles so every player has an independent session and seat token.

### Starting services separately

When individual logs are easier to inspect, run these in separate terminals:

```bash
php artisan serve
php artisan queue:listen --tries=1
php artisan reverb:start
npm run dev
```

The default Reverb browser endpoint is `ws://127.0.0.1:8080`. If the browser and server are reached through another hostname, update both `REVERB_*` and `VITE_REVERB_*` in `.env`, then restart Reverb and Vite.

## Environment configuration

The checked-in `.env.example` is ready for local SQLite development. Important groups are:

- `DB_*`, `SESSION_DRIVER`, `CACHE_STORE`, and `QUEUE_CONNECTION` for application persistence
- `REVERB_APP_*` for server credentials
- `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME`, and `REVERB_ALLOWED_ORIGINS` for the websocket server
- `VITE_REVERB_*` for the browser websocket endpoint; these are embedded during the frontend build
- `WEBRTC_ICE_SERVERS` for runtime voice relay configuration

Never commit a real `.env`, Reverb secret, or TURN credential.

## Voice chat and TURN

Voice chat uses a full mesh: every participating browser creates a peer connection to every other voice participant. A STUN-only setup can work on friendly networks, but production needs an authenticated TURN relay for restrictive NATs and firewalls.

Configure a JSON array with STUN plus UDP, TCP, and TLS TURN endpoints when available:

```dotenv
WEBRTC_ICE_SERVERS='[{"urls":"stun:stun.example.com:3478"},{"urls":["turn:turn.example.com:3478?transport=udp","turn:turn.example.com:3478?transport=tcp","turns:turn.example.com:5349"],"username":"abyss-player","credential":"replace-me"}]'
```

The application fetches this value after a player authenticates their seat, so TURN credentials are not placed in the Vite bundle. Apply production configuration changes with:

```bash
php artisan config:cache
```

`VITE_WEBRTC_ICE_SERVERS` remains available only as a legacy build-time fallback.

## Testing

Run the backend suite:

```bash
php artisan test
```

Run the JavaScript unit suite and compile a production frontend:

```bash
npm test
npm run build
```

The tests cover game rules, abilities, scoring, room lifecycle, private hand boundaries, real-time authorization, voice signaling, seat recovery, undo history, and frontend state helpers.

For targeted Lord testing in a local or testing environment, visit `/_testing/rooms/{ROOM_CODE}`. That lobby can construct a game using only a selected set of Lords and is not registered in production.

## Architecture

Game state is stored as structured JSON on the `games` row. Public player information lives in `state.seats_public`; private hands live on each `game_seats.private_state` record.

Every game mutation follows the same path:

1. A Vue panel submits a named action with the player's seat index and rejoin token.
2. `GameActionController` validates the token and locks the game row in a database transaction.
3. A dedicated action class authorizes and applies the rule.
4. The resulting state and event are serialized to remove private information.
5. Reverb broadcasts public state to the room and private hand data to the affected seat.
6. Periodic polling reconciles a client if a websocket update was missed.

Useful directories:

```text
app/Actions/Game/             server-authoritative player actions
app/Support/Game/             turn, exploration, scoring, and ability engines
app/Support/Game/Abilities/   Lord ability handlers and target resolvers
resources/js/Pages/           Inertia pages for home, lobby, and board
resources/js/Components/      board panels, overlays, chat, history, and scoring
database/seeders/data/        Lord, location, and ally reference definitions
tests/Feature/                room and complete-flow behavior
tests/Unit/                   isolated rules and scoring behavior
```

## Production checklist

1. Use production database, session, cache, and queue services appropriate for the expected traffic.
2. Serve Laravel over HTTPS and proxy a secure websocket endpoint to the long-running Reverb process.
3. Set `REVERB_ALLOWED_ORIGINS` to the exact public hostnames.
4. Configure an authenticated TURN service for voice chat.
5. Run `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build`.
6. Run `php artisan migrate --force` and cache production configuration.
7. Supervise the PHP application, queue workers, and `php artisan reverb:start` so they restart after failure or deployment.
8. Keep `storage` writable and preserve the production `.env` outside release artifacts.

The repository also includes a self-hosted GitHub Actions workflow in `.github/workflows/deploy.yml`; its activation step expects `/usr/local/sbin/deploy-abyss` and the `/home/abyss-deploy/staging` layout to exist on the runner.
