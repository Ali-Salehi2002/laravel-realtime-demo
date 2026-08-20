import test from 'node:test';
import assert from 'node:assert/strict';

import { normalizeSeatIdentity, seatIdentityFromPage } from '../resources/js/seatIdentity.js';

test('normalizeSeatIdentity accepts server and client seat-index shapes', () => {
  assert.deepEqual(normalizeSeatIdentity({ seat_index: 2, token: 'server-token' }), {
    seatIndex: 2,
    token: 'server-token',
  });
  assert.deepEqual(normalizeSeatIdentity({ seatIndex: 3, token: 'client-token' }), {
    seatIndex: 3,
    token: 'client-token',
  });
});

test('seatIdentityFromPage prefers the authoritative session identity', () => {
  assert.deepEqual(seatIdentityFromPage({
    seatIdentity: { seat_index: 1, token: 'session-token' },
    flash: { claimed_seat_index: 4, rejoin_token: 'flash-token' },
  }), { seatIndex: 1, token: 'session-token' });
});

test('seatIdentityFromPage falls back to join flash data', () => {
  assert.deepEqual(seatIdentityFromPage({
    flash: { claimed_seat_index: 0, rejoin_token: 'flash-token' },
  }), { seatIndex: 0, token: 'flash-token' });
  assert.equal(seatIdentityFromPage({ seatIdentity: null, flash: {} }), null);
});
