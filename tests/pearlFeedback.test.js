import test from 'node:test';
import assert from 'node:assert/strict';

import {
  allyCardsGainedBetween,
  councilRacesReducedBetween,
  monsterTokenChangesBetween,
  pearlChangesBetween,
} from '../resources/js/pearlFeedback.js';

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

test('monsterTokenChangesBetween reports token awards and steals', () => {
  const changes = monsterTokenChangesBetween(
    [
      { seat_index: 0, monster_tokens_held: 1 },
      { seat_index: 1, monster_tokens_held: 3 },
    ],
    [
      { seat_index: 0, monster_tokens_held: 2 },
      { seat_index: 1, monster_tokens_held: 2 },
    ],
  );

  assert.deepEqual(changes, [
    { seatIndex: 0, before: 1, after: 2, delta: 1 },
    { seatIndex: 1, before: 3, after: 2, delta: -1 },
  ]);
});

test('allyCardsGainedBetween reports only cards newly added to one player hand', () => {
  const gained = allyCardsGainedBetween(
    [{ seat_index: 1, hand: [{ type: 'ally', race: 'crab', value: 2 }] }],
    [{
      seat_index: 1,
      hand: [
        { type: 'ally', race: 'crab', value: 2 },
        { type: 'ally', race: 'crab', value: 2 },
        { type: 'ally', race: 'crab', value: 4 },
      ],
    }],
    1,
  );

  assert.deepEqual(gained, [
    { type: 'ally', race: 'crab', value: 2 },
    { type: 'ally', race: 'crab', value: 4 },
  ]);
});

test('councilRacesReducedBetween reports stacks that lost allies', () => {
  assert.deepEqual(
    councilRacesReducedBetween(
      { crab: 2, octopus: 1, jellyfish: 0 },
      { crab: 0, octopus: 1, jellyfish: 0 },
    ),
    ['crab'],
  );
});
