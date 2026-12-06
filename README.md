# Abyss — Real-Time Multiplayer Web Application (اعماق)

Abyss is a Persian-first, right-to-left web application for turn-based matches of 2–5 players. Ali Salehi independently developed it as a personal engineering project inspired by the commercial [Abyss board game](https://www.brunocathala.com/abyss/), designed by Bruno Cathala and Charles Chevallier, illustrated by Xavier Collette and published by Bombyx.

The project demonstrates skills applicable to multi-user business software and collaboration tools, including transactional workflows, real-time synchronisation, access control for seat-specific data and recovery after a lost connection.

## Engineering objectives

- Keep the server authoritative for game rules and state transitions, even when several clients act at once.
- Give players and spectators a shared board view while enforcing seat-level access to full hand records and voice signalling.
- Let players resume their seats after a refresh or disconnection and reconcile state when a WebSocket update is missed.
- Test rule edge cases, the room lifecycle and channel authorisation independently of the browser UI.

## Features

- Shareable room codes, a lobby for 2–5 players, persistent seat rejoining and in-room rematches.
- Server-side exploration, monster encounters, council support, Lord recruitment and abilities, location control, end-game rules and scoring. Room settings support optional pearl donations and a configurable seven-Lord end-game trigger.
- Live board and lobby updates, connection indicators and reconnection notices for seated players.
- Room chat and opt-in WebRTC voice with microphone controls.
- Action history, player-voted undo, resource feedback, sound effects, ambient music and detailed final scoring.
- Responsive Persian/RTL interface with keyboard controls and reduced-motion support.
- Local and testing environments offer a lobby for selecting the exact Lord pool.

## Screenshots and preview

### Multiplayer lobby

Two players have joined the room. The lobby shows their connection status and three open seats.

![Persian multiplayer lobby showing two connected players and three open seats](public/docs/Screenshot%202026-12-06%20164310.png)

### Active match

The right-to-left board shows the Lord court, exploration track, player areas and the local player's hand.

![Persian game board showing the Lord court, exploration track, player areas and the local player's hand](public/docs/Screenshot%202026-12-06%20164558.png)

The [1200 × 630 social sharing preview](public/images/social-preview-1200x630.webp) shows the project branding.

## Project status and limitations

- The current feature set supports small, room-code-based matches. Anyone with the room code can view the board, player display names and text chat. Claimed seats are required to play, post chat or join voice.
- The interface is currently Persian and right-to-left. Seat recovery depends on the Laravel session or the saved rejoin token in the browser. Refreshing the board reloads the full hand if a private update was missed.
- Voice uses a full mesh sized for up to five players. It requires a compatible browser, a secure context and microphone permission. Some networks require a TURN relay.
- Public distribution of the visual assets, branding and adapted game content is pending the checks below.

## Stack

Versions below are resolved in [`composer.lock`](composer.lock) and [`package-lock.json`](package-lock.json).

| Layer | Technology |
| --- | --- |
| Backend | PHP ^8.2, Laravel 12.64.0, Eloquent |
| Frontend | Vue 3.5.40, Inertia Vue adapter 3.6.1 and Laravel adapter 3.1.1, Vite 6.4.3, Tailwind CSS 4.3.3 |
| Real-time | Laravel Reverb 1.11.0, Laravel Echo 2.4.0, Pusher JS 8.6.0 using the Pusher protocol |
| Voice | Browser WebRTC with runtime STUN/TURN configuration |
| Persistence | SQLite by default, with database-backed sessions, cache and queues. Predis 3.5.1 is available for Redis. |
| Tests | PHPUnit 11.5.56 and Node's built-in test runner |

## Local setup

- PHP 8.2 or newer with the extensions required by Laravel, including PDO SQLite
- Composer 2
- Node.js 20 and npm

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

In Windows PowerShell, use `Copy-Item .env.example .env` for the copy step.

Create the SQLite file if needed, then initialise the schema and reference cards.

```bash
php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"
php artisan migrate --seed
```

Start the Laravel server, queue listener, Reverb and Vite together.

```bash
composer run dev
```

Open `http://127.0.0.1:8000`. Use a separate browser profile for each player when testing multiplayer locally so each has an independent session and seat token.

### Starting services separately

Run each command in its own terminal.

```bash
php artisan serve
php artisan queue:listen --tries=1
php artisan reverb:start
npm run dev
```

The default browser WebSocket endpoint is `ws://127.0.0.1:8080`. If the endpoints change, update the relevant Reverb settings, restart the affected services and rebuild deployed frontend assets.

## Environment configuration

[`.env.example`](.env.example) provides local SQLite and Reverb defaults.

| Settings | Purpose |
| --- | --- |
| `DB_*`, `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` | Application persistence and background jobs |
| `BROADCAST_CONNECTION=reverb`, `REVERB_APP_*` | Reverb broadcasting connection and application credentials |
| `REVERB_SERVER_HOST`, `REVERB_SERVER_PORT` | Address and port the Reverb process binds to |
| `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` | Endpoint Laravel publishes events to |
| `REVERB_ALLOWED_ORIGINS` | Comma-separated list of permitted browser hostnames |
| `VITE_REVERB_APP_KEY`, `VITE_REVERB_HOST`, `VITE_REVERB_PORT`, `VITE_REVERB_SCHEME` | Public connection settings embedded in the frontend build |
| `WEBRTC_ICE_SERVERS` | Runtime ICE server configuration for voice |

Keep the real `.env`, the Reverb app secret and TURN credentials out of Git. Treat all `VITE_*` variables as public.

### Voice chat and TURN

Each participating browser opens a WebRTC peer connection to every other voice participant. Laravel accepts offers, answers and ICE candidates over authenticated HTTP requests. Reverb forwards the signals on the recipient's private seat channel. Audio travels directly between peers or through a TURN relay when needed.

Set `WEBRTC_ICE_SERVERS` to a JSON array with STUN and, where needed, authenticated TURN endpoints. This example uses placeholders.

```dotenv
WEBRTC_ICE_SERVERS='[{"urls":"stun:stun.example.com:3478"},{"urls":["turn:turn.example.com:3478?transport=udp","turn:turn.example.com:3478?transport=tcp","turns:turn.example.com:5349"],"username":"example-user","credential":"replace-me"}]'
```

The application returns this configuration to a browser after authenticating its seat. Browsers receive the configured credentials, so use scoped, short-lived credentials for a public service. Apply runtime configuration changes with `php artisan config:cache` on deployments that cache configuration. The legacy `VITE_WEBRTC_ICE_SERVERS` fallback exposes its values in the frontend build.

## Architecture

The `games` row stores the authoritative match state as JSON and an event sequence number. Each `game_seats.private_state` record contains the full hand for that seat.

1. A Vue panel submits a named action over HTTP with the player's seat index and rejoin token.
2. `GameActionController` opens a database transaction, requests a write lock on the game row and checks the token against the stored hash.
3. A dedicated action class authorises the move and applies the rule. Laravel saves the resulting state and records a sequenced event.
4. After the transaction commits, Reverb broadcasts the serialised board and event to the public room channel. The acting seat receives its full hand on its private channel and in the HTTP response. A successful undo broadcasts refreshed hands to each seat on its own channel.
5. The board uses periodic HTTP polling and resynchronises when the tab regains focus. Browser session data and local storage help the client recover its seat. Authenticated Reverb presence channels track room and voice membership.

```mermaid
flowchart LR
    Browser["Vue / Inertia browser"]
    App["Laravel controllers and game actions"]
    DB[("Match state, seats, events and chat")]
    Reverb["Laravel Reverb"]
    Peer["Other voice participant"]

    Browser -->|"HTTP actions, state polling and voice signalling"| App
    App -->|"Transactions and reads"| DB
    App -->|"Broadcast board, chat, hands and voice signals"| Reverb
    Reverb -->|"WebSockets: public room, private seat and presence"| Browser
    Browser <-->|"WebRTC audio, direct or via TURN"| Peer
```

| Boundary | Data and access |
| --- | --- |
| Public room | The room code provides access to the board, display names, chat and sanitised event history. Public hand views include card types, races and values. The serializer excludes full deck contents and replaces council piles with counts. |
| Authenticated seat | Full hand records and card IDs are available to the matching seat through the hand endpoint and private channel. Voice signals use the same private channel. Room and voice presence require credentials for a seat in that room. |
| Server storage | Rejoin-token hashes, full match state, raw events and undo snapshots are stored server-side. The public serializer currently passes pending interaction data through, so visibility of seat-specific choices requires review before supporting confidential matches. |

| Directory | Responsibility |
| --- | --- |
| [`app/Actions/Game/`](app/Actions/Game) | Game action authorisation and mutations |
| [`app/Support/Game/`](app/Support/Game) | Turn, exploration, scoring, ability and serialisation logic |
| [`resources/js/Pages/`](resources/js/Pages) and [`resources/js/Components/`](resources/js/Components) | Inertia pages, board panels, chat, history and scoring |
| [`database/seeders/data/`](database/seeders/data) | Lord, location and ally reference definitions |
| [`tests/Feature/`](tests/Feature) and [`tests/Unit/`](tests/Unit) | Room integration tests and isolated rule tests |

## Testing

Use the local environment and start Reverb for broadcast authorisation. Build the frontend assets so Laravel can load the Vite manifest in page-rendering tests.

```bash
npm run build
php artisan test
npm test
```

The backend suite uses in-memory SQLite and covers game rules, abilities, scoring, room lifecycle, public hand views, seat access, channel authorisation, voice signalling and undo history. The JavaScript suite covers seat recovery, presence, voice session and SDP helpers, feedback, audio preferences and post-game summaries.

For targeted Lord testing, visit `/_testing/rooms/{ROOM_CODE}` in a local or testing environment. The lobby starts a game with a selected set of Lords. These routes are registered only in those environments.

## Production checklist

1. Set `APP_ENV=production` and `APP_DEBUG=false`. Use database, session, cache and queue services appropriate for the expected traffic.
2. Serve Laravel over HTTPS and proxy the secure WebSocket endpoint to a long-running Reverb process.
3. Restrict `REVERB_ALLOWED_ORIGINS` to the intended hostnames and configure the public `VITE_REVERB_*` connection settings before building.
4. Configure authenticated TURN for voice and manage credential lifetime and relay usage.
5. Run `composer install --no-dev --optimize-autoloader` and `npm ci && npm run build`.
6. Run `php artisan migrate --force` and `php artisan config:cache` using the production configuration.
7. Supervise the PHP application, queue workers and `php artisan reverb:start` so they restart after failure or deployment.
8. Keep `storage` writable and store production secrets outside release artefacts.

The [GitHub Actions workflow](.github/workflows/deploy.yml) uses a self-hosted Linux runner. It installs production PHP dependencies, builds the frontend, stages the release with `rsync` and calls a host-managed activation script. The workflow relies on runner setup, activation and reverse proxy configuration outside the repository.

## Third-party intellectual property and asset attribution

| Asset | Source and permissions |
| --- | --- |
| Board backdrop, Lord and ally card art, location tiles, branding and preview | PNG originals in `public/lords/`, `public/allys/`, `public/tiles/` and `public/images/` contain metadata identifying OpenAI image generation. Review the inputs, visual similarity to published game art, any marks in the logo and favicon, and applicable permissions before public redistribution. |
| Game names and rule content | The Persian card and rule descriptions in [`database/seeders/data/`](database/seeders/data) draw on the commercial game. The repository contains no documented publisher permission. Check the branding and text against the published game and replace or clear any third-party material before public distribution. |
| Sound effects | The [audio notes](public/audio/README.md) identify Kenney's [Interface Sounds](https://kenney.nl/assets/interface-sounds) pack. Kenney publishes it under [CC0](https://creativecommons.org/publicdomain/zero/1.0/). |
| Ambient music | The audio notes identify the OGG as a conversion of Pixabay's [Ambient](https://pixabay.com/sound-effects/ambient-23335/). The [Pixabay Content License](https://pixabay.com/service/terms/) restricts stand-alone redistribution. Verify the track's original terms and whether including the directly downloadable audio file in a public repository is permitted. |
| Game icons | [Game-icons.net](https://game-icons.net/about.html) via Iconify, under [CC BY 3.0](https://creativecommons.org/licenses/by/3.0/). Lorc created Crab, Crossed Swords, Jellyfish, Octopus and Sea Dragon. Delapouite created Fish Monster, Pearl Necklace and Seahorse. Faithtoken created Nautilus Shell. |
| Interface icons | [Material Design Icons by Pictogrammers](https://pictogrammers.com/library/mdi/) via Iconify, under the [Apache License 2.0](https://pictogrammers.com/docs/general/license/). |
| Typeface | [Vazirmatn](https://github.com/rastikerdar/vazirmatn) is released under the SIL Open Font License 1.1 and loaded from Google Fonts when available. The project uses system fallbacks and bundles no font files. |
| Libraries | Dependencies retain their respective licences. See the Composer and npm lockfiles and upstream notices. The Composer manifest declares MIT and the repository has no root licence file. |

Attribution records the source. Public redistribution depends on the applicable licence or permission from the rights holder.

## Author

**Ali Salehi** · Full-Stack Laravel Developer

[Portfolio](https://ali-salehi.me/) · [LinkedIn](https://www.linkedin.com/in/ali-salehi-web/) · [ali.salehi.web@gmail.com](mailto:ali.salehi.web@gmail.com)
