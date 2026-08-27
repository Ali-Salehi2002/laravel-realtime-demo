import assert from 'node:assert/strict';
import test from 'node:test';

import {
  joinRoomPresence,
  presenceSeatIndex,
  presenceSeatIndexes,
} from '../resources/js/roomPresence.js';

test('normalizes and de-duplicates seat identities from room presence members', () => {
  assert.equal(presenceSeatIndex({ seat_index: '2' }), 2);
  assert.equal(presenceSeatIndex({ seatIndex: 4 }), 4);
  assert.equal(presenceSeatIndex({ seat_index: -1 }), null);
  assert.equal(presenceSeatIndex({ seat_index: 'unknown' }), null);
  assert.deepEqual(presenceSeatIndexes([
    { seat_index: 3 },
    { seat_index: '1' },
    { seat_index: 3 },
    { display_name: 'spectator' },
  ]), [1, 3]);
});

test('forwards presence membership changes and leaves the exact room channel', () => {
  const handlers = {};
  const channel = {
    here(callback) { handlers.here = callback; return this; },
    joining(callback) { handlers.joining = callback; return this; },
    leaving(callback) { handlers.leaving = callback; return this; },
    error(callback) { handlers.error = callback; return this; },
  };
  const calls = [];
  const echo = {
    join(name) { calls.push(['join', name]); return channel; },
    leave(name) { calls.push(['leave', name]); },
  };
  const events = [];

  const presence = joinRoomPresence(echo, 'ABYSS', {
    onHere: (seats) => events.push(['here', seats]),
    onJoin: (seat) => events.push(['join', seat]),
    onLeave: (seat) => events.push(['leave', seat]),
    onError: () => events.push(['error']),
  });

  handlers.here([{ seat_index: 2 }, { seat_index: 0 }]);
  handlers.joining({ seat_index: 1 });
  handlers.leaving({ seat_index: 2 });
  handlers.error(new Error('offline'));
  presence.leave();

  assert.deepEqual(calls, [
    ['join', 'games.ABYSS.presence'],
    ['leave', 'games.ABYSS.presence'],
  ]);
  assert.deepEqual(events, [
    ['here', [0, 2]],
    ['join', 1],
    ['leave', 2],
    ['error'],
  ]);
});
