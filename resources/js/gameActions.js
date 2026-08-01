let handUpdater = null;

/** Called once from Board.vue so actions that change your hand update the UI immediately. */
export function registerHandUpdater(fn) {
  handUpdater = fn;
}

export async function sendAction(roomCode, mySeat, action, input = {}) {
    const res = await fetch(`/rooms/${roomCode}/actions`, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
      },
      body: JSON.stringify({ seat_index: mySeat.seatIndex, rejoin_token: mySeat.token, action, input }),
    });
  
    const data = await res.json().catch(() => ({}));
    if (!res.ok) throw new Error(data.message || `Action failed (${res.status})`);
    if (handUpdater && Array.isArray(data.hand)) handUpdater(data.hand);
    return data;
  }