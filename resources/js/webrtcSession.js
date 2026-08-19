export function normalizeSdp(sdp) {
  let normalized = String(sdp).replace(/^\uFEFF/, '');

  // Some signaling stacks hand back SDP after an extra JSON-encoding pass.
  // Only decode escaped newlines when there are no real newlines to avoid
  // changing legitimate SDP attribute values.
  if (!/[\r\n\u2028\u2029]/.test(normalized) && /\\(?:r\\n|n|r)/.test(normalized)) {
    normalized = normalized.replace(/\\r\\n|\\n|\\r/g, '\n');
  }

  normalized = normalized
    .replace(/\r\n|\r|\u2028|\u2029/g, '\n')
    .replace(/\n+$/, '');

  return `${normalized.replace(/\n/g, '\r\n')}\r\n`;
}

export function shouldInitiatePeer(localSeatIndex, remoteSeatIndex) {
  return Number.isInteger(localSeatIndex)
    && Number.isInteger(remoteSeatIndex)
    && localSeatIndex >= 0
    && remoteSeatIndex >= 0
    && localSeatIndex !== remoteSeatIndex
    && localSeatIndex < remoteSeatIndex;
}
