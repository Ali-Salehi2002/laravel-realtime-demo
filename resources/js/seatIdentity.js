const MAX_ROOM_SEATS = 5;

export function normalizeSeatIdentity(identity = null) {
    const seatIndex = Number(identity?.seat_index ?? identity?.seatIndex);
    const token = identity?.token;

    if (
      Number.isInteger(seatIndex)
      && seatIndex >= 0
      && seatIndex < MAX_ROOM_SEATS
      && typeof token === 'string'
      && token.length > 0
    ) {
      return { seatIndex, token };
    }

    return null;
}

export function seatIdentityFromPage(pageProps = {}) {
    const sessionIdentity = normalizeSeatIdentity(pageProps.seatIdentity);
    if (sessionIdentity) return sessionIdentity;

    return normalizeSeatIdentity({
      seat_index: pageProps.flash?.claimed_seat_index,
      token: pageProps.flash?.rejoin_token,
    });
}

export function findMySeat(roomCode, serverIdentity = null) {
  const normalizedIdentity = normalizeSeatIdentity(serverIdentity);
  try {
    const storage = globalThis.localStorage;
    if (normalizedIdentity) {
      storage?.setItem(`abyss:${roomCode}:seat:${normalizedIdentity.seatIndex}`, normalizedIdentity.token);
    } else {
      for (let i = 0; i < MAX_ROOM_SEATS; i++) {
        const token = storage?.getItem(`abyss:${roomCode}:seat:${i}`);
        if (token) return { seatIndex: i, token };
      }
    }
  } catch {
    // The server identity also works in browsers that block local storage.
  }
  return normalizedIdentity;
}
