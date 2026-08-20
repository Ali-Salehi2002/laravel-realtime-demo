function seatResourceChangesBetween(previousSeats = [], nextSeats = [], field) {
  const previousList = Array.isArray(previousSeats) ? previousSeats : [];
  const nextList = Array.isArray(nextSeats) ? nextSeats : [];
  const previousValues = new Map(
    previousList.map((seat) => [String(seat.seat_index), Number(seat[field] ?? 0)]),
  );

  return nextList.flatMap((seat) => {
    const seatKey = String(seat.seat_index);
    if (!previousValues.has(seatKey)) return [];

    const before = previousValues.get(seatKey);
    const after = Number(seat[field] ?? 0);
    const delta = after - before;

    if (!Number.isFinite(delta) || delta === 0) return [];

    return [{ seatIndex: seat.seat_index, before, after, delta }];
  });
}

export function pearlChangesBetween(previousSeats = [], nextSeats = []) {
  return seatResourceChangesBetween(previousSeats, nextSeats, 'pearls');
}

export function monsterTokenChangesBetween(previousSeats = [], nextSeats = []) {
  return seatResourceChangesBetween(previousSeats, nextSeats, 'monster_tokens_held');
}

function allyCardSignature(card = {}) {
  return `${card.type ?? 'ally'}:${card.race ?? ''}:${card.value ?? ''}`;
}

export function allyCardsGainedBetween(previousSeats = [], nextSeats = [], seatIndex) {
  const previousSeat = (previousSeats ?? []).find((seat) => seat.seat_index === seatIndex);
  const nextSeat = (nextSeats ?? []).find((seat) => seat.seat_index === seatIndex);
  if (!previousSeat || !nextSeat) return [];

  const remainingPreviousCards = new Map();
  for (const card of previousSeat.hand ?? []) {
    const signature = allyCardSignature(card);
    remainingPreviousCards.set(signature, (remainingPreviousCards.get(signature) ?? 0) + 1);
  }

  return (nextSeat.hand ?? []).flatMap((card) => {
    const signature = allyCardSignature(card);
    const remaining = remainingPreviousCards.get(signature) ?? 0;
    if (remaining > 0) {
      remainingPreviousCards.set(signature, remaining - 1);
      return [];
    }

    return [{
      type: card.type ?? 'ally',
      race: card.race ?? null,
      value: card.value ?? null,
    }];
  });
}

export function councilRacesReducedBetween(previousCouncil = {}, nextCouncil = {}) {
  return Object.keys(previousCouncil ?? {}).filter(
    (race) => Number(nextCouncil?.[race] ?? 0) < Number(previousCouncil?.[race] ?? 0),
  );
}

export function createGameSoundPlayer() {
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

  function noise({ at, duration, volume, cutoff }) {
    const frameCount = Math.ceil(context.sampleRate * duration);
    const buffer = context.createBuffer(1, frameCount, context.sampleRate);
    const samples = buffer.getChannelData(0);
    let previous = 0;

    for (let index = 0; index < frameCount; index += 1) {
      const white = Math.random() * 2 - 1;
      previous = previous * 0.82 + white * 0.18;
      samples[index] = previous;
    }

    const source = context.createBufferSource();
    const filter = context.createBiquadFilter();
    const envelope = context.createGain();
    source.buffer = buffer;
    filter.type = 'lowpass';
    filter.frequency.setValueAtTime(cutoff, at);
    filter.frequency.exponentialRampToValueAtTime(Math.max(80, cutoff * 0.52), at + duration);
    envelope.gain.setValueAtTime(0.0001, at);
    envelope.gain.exponentialRampToValueAtTime(volume, at + 0.018);
    envelope.gain.exponentialRampToValueAtTime(0.0001, at + duration);
    source.connect(filter);
    filter.connect(envelope);
    envelope.connect(context.destination);
    source.start(at);
    source.stop(at + duration + 0.02);
  }

  function safelyPlay(schedule) {
    if (!unlocked || context?.state !== 'running') return;

    try {
      schedule(context.currentTime + 0.012);
    } catch {
      unlocked = false;
    }
  }

  function playPearls(changes) {
    if (!changes.length) return;

    safelyPlay((now) => {
      const hasGain = changes.some(({ delta }) => delta > 0);
      const hasLoss = changes.some(({ delta }) => delta < 0);

      if (hasLoss) {
        tone({ from: 360, to: 175, at: now, duration: 0.26, volume: 0.034 });
        tone({ from: 245, to: 135, at: now + 0.025, duration: 0.3, volume: 0.018, type: 'triangle' });
      }

      if (hasGain) {
        const start = now + (hasLoss ? 0.11 : 0);
        tone({ from: 490, to: 735, at: start, duration: 0.22, volume: 0.035 });
        tone({ from: 720, to: 980, at: start + 0.075, duration: 0.24, volume: 0.021, type: 'triangle' });
      }
    });
  }

  function playMonsterEncounter() {
    safelyPlay((now) => {
      noise({ at: now, duration: 0.52, volume: 0.024, cutoff: 430 });
      tone({ from: 112, to: 54, at: now, duration: 0.5, volume: 0.035, type: 'sawtooth' });
      tone({ from: 67, to: 43, at: now + 0.045, duration: 0.58, volume: 0.027, type: 'triangle' });
    });
  }

  function playMonsterDefeat() {
    safelyPlay((now) => {
      noise({ at: now, duration: 0.28, volume: 0.037, cutoff: 920 });
      tone({ from: 185, to: 48, at: now, duration: 0.3, volume: 0.041, type: 'triangle' });
      tone({ from: 72, to: 46, at: now + 0.06, duration: 0.4, volume: 0.025 });
    });
  }

  function playMonsterTokens(changes) {
    if (!changes.length) return;

    safelyPlay((now) => {
      const hasGain = changes.some(({ delta }) => delta > 0);
      const hasLoss = changes.some(({ delta }) => delta < 0);

      if (hasLoss) {
        tone({ from: 205, to: 74, at: now, duration: 0.24, volume: 0.029, type: 'triangle' });
        noise({ at: now + 0.02, duration: 0.2, volume: 0.014, cutoff: 680 });
      }

      if (hasGain) {
        const start = now + (hasLoss ? 0.1 : 0);
        tone({ from: 118, to: 92, at: start, duration: 0.19, volume: 0.034, type: 'square' });
        tone({ from: 185, to: 265, at: start + 0.07, duration: 0.25, volume: 0.022, type: 'triangle' });
      }
    });
  }

  function playCouncilSupport(cardCount = 1) {
    safelyPlay((now) => {
      noise({ at: now, duration: 0.16, volume: 0.011, cutoff: 2400 });
      noise({ at: now + 0.055, duration: 0.13, volume: 0.008, cutoff: 1800 });
      tone({ from: 330, to: 440, at: now + 0.035, duration: 0.2, volume: 0.022, type: 'triangle' });
      tone({ from: 494, to: 659, at: now + 0.105, duration: 0.25, volume: 0.018 });
      if (cardCount > 1) {
        tone({ from: 587, to: 784, at: now + 0.175, duration: 0.22, volume: 0.012, type: 'triangle' });
      }
    });
  }

  function dispose() {
    unlocked = false;
    if (context && context.state !== 'closed') context.close()?.catch(() => {});
    context = null;
  }

  return {
    unlock,
    playPearls,
    playMonsterEncounter,
    playMonsterDefeat,
    playMonsterTokens,
    playCouncilSupport,
    dispose,
  };
}
