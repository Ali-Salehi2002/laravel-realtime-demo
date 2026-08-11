import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

export function makeEcho(rejoinToken, roomCode = null, seatIndex = null) {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;

    const scheme =
        import.meta.env.VITE_REVERB_SCHEME ||
        (window.location.protocol === 'https:' ? 'https' : 'http');

    const useTLS = scheme === 'https';
    const port = Number(
        import.meta.env.VITE_REVERB_PORT || (useTLS ? 443 : 80),
    );

    return new Echo({
        broadcaster: 'reverb',
        key: import.meta.env.VITE_REVERB_APP_KEY,
        wsHost:
            import.meta.env.VITE_REVERB_HOST ||
            window.location.hostname,
        wsPort: port,
        wssPort: port,
        forceTLS: useTLS,
        enabledTransports: ['ws'],
        auth: {
            headers: {
                'X-CSRF-TOKEN': csrfToken,
                ...(rejoinToken
                    ? { 'X-Rejoin-Token': rejoinToken }
                    : {}),
                ...(roomCode ? { 'X-Room-Code': roomCode } : {}),
                ...(seatIndex !== null && seatIndex !== undefined
                    ? { 'X-Seat-Index': String(seatIndex) }
                    : {}),
            },
        },
    });
}