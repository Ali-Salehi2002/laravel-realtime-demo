export function pearlChangesBetween(previousSeats = [], nextSeats = []) {
  const previousList = Array.isArray(previousSeats) ? previousSeats : [];
  const nextList = Array.isArray(nextSeats) ? nextSeats : [];
  const previousPearls = new Map(
    previousList.map((seat) => [String(seat.seat_index), Number(seat.pearls ?? 0)]),
  );

  return nextList.flatMap((seat) => {
    const seatKey = String(seat.seat_index);
    if (!previousPearls.has(seatKey)) return [];

    const before = previousPearls.get(seatKey);
    const after = Number(seat.pearls ?? 0);
    const delta = after - before;

    if (!Number.isFinite(delta) || delta === 0) return [];

    return [{ seatIndex: seat.seat_index, before, after, delta }];
  });
}

export function createPearlSoundPlayer() {
  let context = null;
  let unlocked = false;

  function audioContextClass() {
    return globalThis.AudioContext ?? globalThis.webkitAudioContext ?? null;
  }

  async function unlock() {
    const AudioContextClass = audioContextClass();
    if (!AudioContextClass) return false;

    try {
      if (!context || context.state === 'closed') context = new AudioContextClass();
      if (context.state !== 'running') await context.resume();
      unlocked = context.state === 'running';
    } catch {
      unlocked = false;
    }

    return unlocked;
  }

  function tone({ from, to, at, duration, volume, type = 'sine' }) {
    const oscillator = context.createOscillator();
    const envelope = context.createGain();

    oscillator.type = type;
    oscillator.frequency.setValueAtTime(from, at);
    oscillator.frequency.exponentialRampToValueAtTime(to, at + duration);
    envelope.gain.setValueAtTime(0.0001, at);
    envelope.gain.exponentialRampToValueAtTime(volume, at + 0.018);
    envelope.gain.exponentialRampToValueAtTime(0.0001, at + duration);

    oscillator.connect(envelope);
    envelope.connect(context.destination);
    oscillator.start(at);
    oscillator.stop(at + duration + 0.02);
  }

  function play(changes) {
    if (!unlocked || context?.state !== 'running' || !changes.length) return;

    try {
      const hasGain = changes.some(({ delta }) => delta > 0);
      const hasLoss = changes.some(({ delta }) => delta < 0);
      const now = context.currentTime + 0.012;

      if (hasLoss) {
        tone({ from: 360, to: 175, at: now, duration: 0.26, volume: 0.034 });
        tone({ from: 245, to: 135, at: now + 0.025, duration: 0.3, volume: 0.018, type: 'triangle' });
      }

      if (hasGain) {
        const start = now + (hasLoss ? 0.11 : 0);
        tone({ from: 490, to: 735, at: start, duration: 0.22, volume: 0.035 });
        tone({ from: 720, to: 980, at: start + 0.075, duration: 0.24, volume: 0.021, type: 'triangle' });
      }
    } catch {
      unlocked = false;
    }
  }

  function dispose() {
    unlocked = false;
    if (context && context.state !== 'closed') context.close()?.catch(() => {});
    context = null;
  }

  return { unlock, play, dispose };
}
