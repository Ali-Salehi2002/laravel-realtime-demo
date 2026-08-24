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

export function totalAvailableKeys(seat = {}, lordDefs = {}) {
  const lordKeys = (seat.recruited_lords ?? [])
    .filter((lord) => lord.status === 'free')
    .reduce((sum, lord) => sum + Number(lordDefs[lord.lord_slug]?.key_count ?? 0), 0);

  return Number(seat.free_keys ?? 0) + lordKeys;
}

export function keyChangesBetween(previousSeats = [], nextSeats = [], lordDefs = {}) {
  const previousWithTotals = (previousSeats ?? []).map((seat) => ({
    ...seat,
    available_keys: totalAvailableKeys(seat, lordDefs),
  }));
  const nextWithTotals = (nextSeats ?? []).map((seat) => ({
    ...seat,
    available_keys: totalAvailableKeys(seat, lordDefs),
  }));

  return seatResourceChangesBetween(previousWithTotals, nextWithTotals, 'available_keys');
}

function collectionDifference(source = [], removed = [], signature) {
  const remaining = new Map();
  for (const item of removed ?? []) {
    const key = signature(item);
    remaining.set(key, (remaining.get(key) ?? 0) + 1);
  }

  return (source ?? []).filter((item) => {
    const key = signature(item);
    const count = remaining.get(key) ?? 0;
    if (count === 0) return true;
    remaining.set(key, count - 1);
    return false;
  });
}

function seatCollectionChangesBetween(previousSeats = [], nextSeats = [], field, signature) {
  const previousBySeat = new Map(
    (previousSeats ?? []).map((seat) => [String(seat.seat_index), seat]),
  );

  return (nextSeats ?? []).flatMap((nextSeat) => {
    const previousSeat = previousBySeat.get(String(nextSeat.seat_index));
    if (!previousSeat) return [];

    const before = previousSeat[field] ?? [];
    const after = nextSeat[field] ?? [];
    const gained = collectionDifference(after, before, signature);
    const lost = collectionDifference(before, after, signature);
    if (!gained.length && !lost.length) return [];

    return [{
      seatIndex: nextSeat.seat_index,
      before: before.length,
      after: after.length,
      delta: after.length - before.length,
      gained,
      lost,
    }];
  });
}

export function lordChangesBetween(previousSeats = [], nextSeats = []) {
  return seatCollectionChangesBetween(
    previousSeats,
    nextSeats,
    'recruited_lords',
    (lord) => String(lord.instance_id),
  );
}

export function locationChangesBetween(previousSeats = [], nextSeats = []) {
  return seatCollectionChangesBetween(
    previousSeats,
    nextSeats,
    'controlled_locations',
    (slug) => String(slug),
  );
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

  function noise({ at, duration, volume, cutoff, toCutoff = null, filterType = 'lowpass' }) {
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
    filter.type = filterType;
    filter.frequency.setValueAtTime(cutoff, at);
    filter.frequency.exponentialRampToValueAtTime(
      Math.max(80, toCutoff ?? cutoff * 0.52),
      at + duration,
    );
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

  function playKeys(changes) {
    if (!changes.length) return;

    safelyPlay((now) => {
      now += 0.06;
      const hasGain = changes.some(({ delta }) => delta > 0);
      const hasLoss = changes.some(({ delta }) => delta < 0);

      if (hasLoss) {
        tone({ from: 840, to: 310, at: now, duration: 0.2, volume: 0.024, type: 'square' });
        tone({ from: 510, to: 190, at: now + 0.045, duration: 0.28, volume: 0.019, type: 'triangle' });
      }

      if (hasGain) {
        const start = now + (hasLoss ? 0.13 : 0);
        tone({ from: 620, to: 940, at: start, duration: 0.18, volume: 0.024, type: 'triangle' });
        tone({ from: 930, to: 1320, at: start + 0.075, duration: 0.28, volume: 0.017, type: 'sine' });
        tone({ from: 1240, to: 1480, at: start + 0.15, duration: 0.24, volume: 0.01, type: 'triangle' });
      }
    });
  }

  function playLords(changes) {
    if (!changes.length) return;

    safelyPlay((now) => {
      now += 0.14;
      const hasGain = changes.some(({ gained }) => gained?.length);
      const hasLoss = changes.some(({ lost }) => lost?.length);

      if (hasLoss) {
        noise({
          at: now,
          duration: 0.16,
          volume: 0.018,
          cutoff: 1100,
          toCutoff: 2600,
          filterType: 'highpass',
        });
        noise({
          at: now + 0.075,
          duration: 0.13,
          volume: 0.012,
          cutoff: 1450,
          toCutoff: 3200,
          filterType: 'highpass',
        });
        tone({ from: 260, to: 105, at: now + 0.02, duration: 0.32, volume: 0.024, type: 'triangle' });
      }

      if (hasGain) {
        const start = now + (hasLoss ? 0.18 : 0);
        noise({
          at: start,
          duration: 0.12,
          volume: 0.013,
          cutoff: 1250,
          toCutoff: 3000,
          filterType: 'highpass',
        });
        tone({ from: 294, to: 330, at: start + 0.025, duration: 0.27, volume: 0.025, type: 'triangle' });
        tone({ from: 440, to: 494, at: start + 0.1, duration: 0.3, volume: 0.02, type: 'sawtooth' });
        tone({ from: 587, to: 659, at: start + 0.2, duration: 0.34, volume: 0.017, type: 'triangle' });
      }
    });
  }

  function playLocations(changes) {
    if (!changes.length) return;

    safelyPlay((now) => {
      now += 0.24;
      const hasGain = changes.some(({ gained }) => gained?.length);
      const hasLoss = changes.some(({ lost }) => lost?.length);

      if (hasLoss) {
        noise({
          at: now,
          duration: 0.24,
          volume: 0.013,
          cutoff: 950,
          toCutoff: 2300,
          filterType: 'highpass',
        });
        tone({ from: 310, to: 155, at: now + 0.04, duration: 0.3, volume: 0.019, type: 'triangle' });
      }

      if (hasGain) {
        const start = now + (hasLoss ? 0.15 : 0);
        noise({
          at: start,
          duration: 0.28,
          volume: 0.015,
          cutoff: 720,
          toCutoff: 2700,
          filterType: 'highpass',
        });
        tone({ from: 175, to: 170, at: start + 0.12, duration: 0.16, volume: 0.034, type: 'square' });
        tone({ from: 392, to: 587, at: start + 0.16, duration: 0.36, volume: 0.019, type: 'triangle' });
      }
    });
  }

  function playCardReveal(kind = 'ally') {
    safelyPlay((now) => {
      noise({
        at: now,
        duration: 0.1,
        volume: 0.014,
        cutoff: 1250,
        toCutoff: 3500,
        filterType: 'highpass',
      });
      noise({
        at: now + 0.07,
        duration: 0.13,
        volume: 0.01,
        cutoff: 1600,
        toCutoff: 4200,
        filterType: 'highpass',
      });
      if (kind === 'lord') {
        tone({ from: 330, to: 440, at: now + 0.08, duration: 0.25, volume: 0.017, type: 'triangle' });
      }
    });
  }

  function playCouncilSupport(cardCount = 1) {
    safelyPlay((now) => {
      noise({ at: now, duration: 0.16, volume: 0.011, cutoff: 1200, toCutoff: 3600, filterType: 'highpass' });
      noise({ at: now + 0.055, duration: 0.13, volume: 0.008, cutoff: 1650, toCutoff: 4200, filterType: 'highpass' });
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
    playKeys,
    playLords,
    playLocations,
    playCardReveal,
    playCouncilSupport,
    dispose,
  };
}
