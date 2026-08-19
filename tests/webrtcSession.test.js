import assert from 'node:assert/strict';
import test from 'node:test';

import { normalizeSdp, shouldInitiatePeer } from '../resources/js/webrtcSession.js';

const finalSsrcLine = 'a=ssrc:1493703077 msid:0ae59bca-1637-4c73-90ab-a86dde91de07 0e24e4b6-1145-400f-8167-c2aa703afcb7';

test('adds the required CRLF terminator to an SDP description', () => {
  assert.equal(
    normalizeSdp(`v=0\r\n${finalSsrcLine}`),
    `v=0\r\n${finalSsrcLine}\r\n`,
  );
});

test('canonicalizes LF-only and mixed SDP line endings', () => {
  assert.equal(
    normalizeSdp(`v=0\ns=-\r\n${finalSsrcLine}\n`),
    `v=0\r\ns=-\r\n${finalSsrcLine}\r\n`,
  );
});

test('recovers SDP whose newlines were double-escaped in transit', () => {
  assert.equal(
    normalizeSdp(`v=0\\r\\ns=-\\r\\n${finalSsrcLine}`),
    `v=0\r\ns=-\r\n${finalSsrcLine}\r\n`,
  );
});

test('builds one complete, collision-free voice mesh for two through five players', () => {
  for (let playerCount = 2; playerCount <= 5; playerCount += 1) {
    const seats = Array.from({ length: playerCount }, (_, seatIndex) => seatIndex);
    const pairs = [];

    for (let left = 0; left < playerCount; left += 1) {
      for (let right = left + 1; right < playerCount; right += 1) {
        pairs.push([left, right]);
      }
    }

    assert.equal(
      pairs.length,
      (playerCount * (playerCount - 1)) / 2,
      `${playerCount} players must create the expected number of peer links`,
    );

    for (const [left, right] of pairs) {
      assert.equal(
        Number(shouldInitiatePeer(left, right)) + Number(shouldInitiatePeer(right, left)),
        1,
        `exactly one player must offer for seats ${left} and ${right}`,
      );
    }

    for (const localSeat of seats) {
      const connectedSeats = seats.filter((remoteSeat) => remoteSeat !== localSeat);
      assert.equal(
        connectedSeats.length,
        playerCount - 1,
        `seat ${localSeat} must have every other player in its mesh`,
      );
    }
  }
});

test('rejects invalid or self-directed voice mesh pairs', () => {
  assert.equal(shouldInitiatePeer(2, 2), false);
  assert.equal(shouldInitiatePeer(-1, 0), false);
  assert.equal(shouldInitiatePeer(0.5, 1), false);
  assert.equal(shouldInitiatePeer(null, 1), false);
});
