export function findMySeat(roomCode, serverIdentity = null) {
    const serverSeatIndex = Number(serverIdentity?.seat_index ?? serverIdentity?.seatIndex);
    const serverToken = serverIdentity?.token;

    if (
      Number.isInteger(serverSeatIndex)
      && serverSeatIndex >= 0
      && serverSeatIndex < 4
      && typeof serverToken === 'string'
      && serverToken.length > 0
    ) {
      localStorage.setItem(`abyss:${roomCode}:seat:${serverSeatIndex}`, serverToken);
      return { seatIndex: serverSeatIndex, token: serverToken };
    }

    for (let i = 0; i < 4; i++) {
      const token = localStorage.getItem(`abyss:${roomCode}:seat:${i}`);
      if (token) return { seatIndex: i, token };
    }
    return null;
  }
