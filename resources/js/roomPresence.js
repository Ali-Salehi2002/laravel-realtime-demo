export function presenceSeatIndex(member) {
  const value = Number(member?.seat_index ?? member?.seatIndex);
  return Number.isInteger(value) && value >= 0 ? value : null;
}

export function presenceSeatIndexes(members) {
  return [...new Set(
    (Array.isArray(members) ? members : [])
      .map(presenceSeatIndex)
      .filter((seatIndex) => seatIndex !== null),
  )].sort((left, right) => left - right);
}

export function joinRoomPresence(echo, roomCode, callbacks = {}) {
  if (!echo || !roomCode) return null;

  const channelName = `games.${roomCode}.presence`;
  const channel = echo.join(channelName);

  channel
    .here((members) => callbacks.onHere?.(presenceSeatIndexes(members)))
    .joining((member) => {
      const seatIndex = presenceSeatIndex(member);
      if (seatIndex !== null) callbacks.onJoin?.(seatIndex, member);
    })
    .leaving((member) => {
      const seatIndex = presenceSeatIndex(member);
      if (seatIndex !== null) callbacks.onLeave?.(seatIndex, member);
    })
    .error((error) => callbacks.onError?.(error));

  return {
    channel,
    leave() {
      echo.leave(channelName);
    },
  };
}
