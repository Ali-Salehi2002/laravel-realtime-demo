import test from 'node:test';
import assert from 'node:assert/strict';

import { pearlChangesBetween } from '../resources/js/pearlFeedback.js';

test('pearlChangesBetween reports gains and losses by seat', () => {
  const changes = pearlChangesBetween(
    [
      { seat_index: 0, pearls: 2 },
      { seat_index: 1, pearls: 5 },
      { seat_index: 2, pearls: 1 },
    ],
    [
      { seat_index: 2, pearls: 1 },
      { seat_index: 0, pearls: 4 },
      { seat_index: 1, pearls: 3 },
    ],
  );

  assert.deepEqual(changes, [
    { seatIndex: 0, before: 2, after: 4, delta: 2 },
    { seatIndex: 1, before: 5, after: 3, delta: -2 },
  ]);
});

test('pearlChangesBetween ignores initial seats and unchanged values', () => {
  const changes = pearlChangesBetween(
    [{ seat_index: 0, pearls: 2 }],
    [
      { seat_index: 0, pearls: 2 },
      { seat_index: 1, pearls: 3 },
    ],
  );

  assert.deepEqual(changes, []);
});

test('pearlChangesBetween accepts numeric pearl values serialized as strings', () => {
  const changes = pearlChangesBetween(
    [{ seat_index: 0, pearls: '2' }],
    [{ seat_index: 0, pearls: '1' }],
  );

  assert.deepEqual(changes, [{ seatIndex: 0, before: 2, after: 1, delta: -1 }]);
});
