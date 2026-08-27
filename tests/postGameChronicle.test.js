import assert from 'node:assert/strict';
import test from 'node:test';

import { buildPostGameChronicle } from '../resources/js/postGameChronicle.js';

const scores = {
  0: {
    total: 42,
    pearls: 5,
    highest_single_lord: 9,
    lords: 18,
    allies: 8,
    monster_tokens: 10,
    locations: 6,
    breakdown: {
      lords: [{}, {}, {}],
      allies: [{ card_count: 4 }, { values: [5, 2] }],
      monster_tokens: [2, 3, 5],
      locations: [{}, {}],
    },
  },
  1: {
    total: 37,
    pearls: 7,
    highest_single_lord: 7,
    lords: 12,
    allies: 12,
    monster_tokens: 4,
    locations: 9,
    breakdown: {
      lords: [{}, {}, {}, {}],
      allies: [{ card_count: 3 }],
      monster_tokens: [4],
      locations: [{}, {}, {}],
    },
  },
  2: {
    total: 25,
    pearls: 7,
    highest_single_lord: 6,
    lords: 10,
    allies: 5,
    monster_tokens: 0,
    locations: 10,
    breakdown: {
      lords: [{}, {}],
      allies: [{ values: [4, 1] }, { card_count: 4 }],
      monster_tokens: [],
      locations: [{}, {}, {}],
    },
  },
};

test('builds a champion summary and match-wide totals from final scoring details', () => {
  const chronicle = buildPostGameChronicle(scores, 0);

  assert.deepEqual(chronicle.winner, {
    seat_index: 0,
    score: 42,
    margin: 5,
    runner_up_seat: 1,
    signature_categories: ['lords'],
  });
  assert.deepEqual(chronicle.stats, {
    players: 3,
    total_points: 104,
    lords: 9,
    allies: 15,
    monster_tokens: 4,
    locations: 8,
  });
});

test('creates tie-aware awards and omits awards with no achievements', () => {
  const chronicle = buildPostGameChronicle(scores, 0);

  assert.deepEqual(chronicle.awards, [
    { key: 'master_of_court', seat_indices: [1], value: 4 },
    { key: 'alliance_builder', seat_indices: [0, 2], value: 6 },
    { key: 'monster_hunter', seat_indices: [0], value: 3 },
    { key: 'realm_keeper', seat_indices: [1, 2], value: 3 },
    { key: 'pearl_baron', seat_indices: [1, 2], value: 7 },
  ]);

  const empty = buildPostGameChronicle({ 0: { total: 0, pearls: 0, breakdown: {} } }, 0);
  assert.deepEqual(empty.awards, []);
  assert.equal(empty.winner.margin, 0);
});
