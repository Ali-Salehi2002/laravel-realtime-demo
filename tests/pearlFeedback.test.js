import test from 'node:test';
import assert from 'node:assert/strict';

import {
  createGameSoundPlayer,
  keyChangesBetween,
  locationChangesBetween,
  lordChangesBetween,
  monsterTokenChangesBetween,
  pearlChangesBetween,
  totalAvailableKeys,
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

test('keyChangesBetween includes free keys and keys on free lords', () => {
  const lordDefs = {
    keeper: { key_count: 1 },
    elder: { key_count: 3 },
  };
  const previous = [
    {
      seat_index: 0,
      free_keys: 1,
      recruited_lords: [{ instance_id: 'keeper-1', lord_slug: 'keeper', status: 'free' }],
    },
    {
      seat_index: 1,
      free_keys: 0,
      recruited_lords: [{ instance_id: 'elder-2', lord_slug: 'elder', status: 'free' }],
    },
  ];
  const next = [
    {
      seat_index: 0,
      free_keys: 0,
      recruited_lords: [
        { instance_id: 'keeper-1', lord_slug: 'keeper', status: 'covered' },
        { instance_id: 'elder-1', lord_slug: 'elder', status: 'free' },
      ],
    },
    {
      seat_index: 1,
      free_keys: 0,
      recruited_lords: [{ instance_id: 'elder-2', lord_slug: 'elder', status: 'covered' }],
    },
  ];

  assert.equal(totalAvailableKeys(previous[0], lordDefs), 2);
  assert.deepEqual(keyChangesBetween(previous, next, lordDefs), [
    { seatIndex: 0, before: 2, after: 3, delta: 1 },
    { seatIndex: 1, before: 3, after: 0, delta: -3 },
  ]);
});

test('lordChangesBetween reports recruited and removed lord instances', () => {
  const previous = [{
    seat_index: 1,
    recruited_lords: [
      { instance_id: 'old-1', lord_slug: 'old-lord', status: 'free' },
      { instance_id: 'steady-1', lord_slug: 'steady-lord', status: 'free' },
    ],
  }];
  const next = [{
    seat_index: 1,
    recruited_lords: [
      { instance_id: 'steady-1', lord_slug: 'steady-lord', status: 'covered' },
      { instance_id: 'new-1', lord_slug: 'new-lord', status: 'free' },
    ],
  }];

  assert.deepEqual(lordChangesBetween(previous, next), [{
    seatIndex: 1,
    before: 2,
    after: 2,
    delta: 0,
    gained: [{ instance_id: 'new-1', lord_slug: 'new-lord', status: 'free' }],
    lost: [{ instance_id: 'old-1', lord_slug: 'old-lord', status: 'free' }],
  }]);
});

test('locationChangesBetween handles tile gains and losses', () => {
  assert.deepEqual(
    locationChangesBetween(
      [{ seat_index: 0, controlled_locations: ['reef', 'vault'] }],
      [{ seat_index: 0, controlled_locations: ['vault', 'garden'] }],
    ),
    [{
      seatIndex: 0,
      before: 2,
      after: 2,
      delta: 0,
      gained: ['garden'],
      lost: ['reef'],
    }],
  );
});

test('game sound player loops music and mutes music and effects independently', async (t) => {
  const sources = [];
  const oscillators = [];
  let contextClosed = false;

  class FakeAudioContext {
    constructor() {
      this.currentTime = 1;
      this.destination = {};
      this.state = 'suspended';
    }

    createGain() {
      return {
        gain: {
          value: 1,
          setValueAtTime() {},
          exponentialRampToValueAtTime() {},
        },
        connect() {},
      };
    }

    createBufferSource() {
      const source = {
        buffer: null,
        loop: false,
        playbackRate: { value: 1 },
        started: false,
        stopped: false,
        connect() {},
        disconnect() {},
        start() { this.started = true; },
        stop() { this.stopped = true; },
      };
      sources.push(source);

      return source;
    }

    createOscillator() {
      const oscillator = {
        type: 'sine',
        frequency: {
          setValueAtTime() {},
          exponentialRampToValueAtTime() {},
        },
        connect() {},
        start() {},
        stop() {},
      };
      oscillators.push(oscillator);

      return oscillator;
    }

    createBiquadFilter() {
      return {
        type: 'lowpass',
        frequency: {
          setValueAtTime() {},
          exponentialRampToValueAtTime() {},
        },
        connect() {},
      };
    }

    createBuffer(channels, frameCount) {
      return { getChannelData: () => new Float32Array(frameCount) };
    }

    async decodeAudioData() { return { decoded: true }; }
    async resume() { this.state = 'running'; }
    async close() { this.state = 'closed'; contextClosed = true; }
  }

  const originalAudioContext = globalThis.AudioContext;
  globalThis.AudioContext = FakeAudioContext;
  t.after(() => { globalThis.AudioContext = originalAudioContext; });

  const player = createGameSoundPlayer({
    sampleUrls: { turnChange: '/turn-change.ogg' },
    musicUrl: '/background.ogg',
    fetchAudio: async () => ({
      ok: true,
      async arrayBuffer() { return new ArrayBuffer(4); },
    }),
  });

  assert.equal(await player.unlock(), true);
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(sources.length, 1);
  assert.equal(sources[0].loop, true);

  player.setEffectsEnabled(false);
  player.playTurnChange();
  assert.equal(sources.length, 1);

  player.setEffectsEnabled(true);
  player.playTurnChange();
  assert.equal(sources.length, 2);
  assert.equal(sources[1].loop, false);

  player.playCardReveal('ally');
  assert.equal(sources.length, 2);

  player.playCardReveal('lord');
  assert.equal(sources.length, 3);
  assert.equal(oscillators.length, 4);

  player.setMusicEnabled(false);
  assert.equal(sources[0].stopped, true);
  player.setMusicEnabled(true);
  assert.equal(sources.length, 4);
  assert.equal(sources[3].loop, true);

  player.dispose();
  await new Promise((resolve) => setImmediate(resolve));
  assert.equal(contextClosed, true);
});
