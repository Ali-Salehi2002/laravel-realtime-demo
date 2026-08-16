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

test('assigns exactly one offer initiator to every peer in a three-player mesh', () => {
  const pairs = [[0, 1], [0, 2], [1, 2]];

  for (const [left, right] of pairs) {
    assert.notEqual(
      shouldInitiatePeer(left, right),
      shouldInitiatePeer(right, left),
    );
  }

  assert.equal(shouldInitiatePeer(0, 1), true);
  assert.equal(shouldInitiatePeer(0, 2), true);
  assert.equal(shouldInitiatePeer(1, 2), true);
});
