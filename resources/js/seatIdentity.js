export function findMySeat(roomCode) {
    for (let i = 0; i < 4; i++) {
      const token = localStorage.getItem(`abyss:${roomCode}:seat:${i}`);
      if (token) return { seatIndex: i, token };
    }
    return null;
  }