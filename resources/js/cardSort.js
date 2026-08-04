const RACE_ORDER = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];

export function sortHand(cards) {
  return [...cards].sort((a, b) => {
    const raceDiff = RACE_ORDER.indexOf(a.race) - RACE_ORDER.indexOf(b.race);
    if (raceDiff !== 0) return raceDiff;
    return b.value - a.value; // descending within each race
  });
}

export function isGroupStart(sorted, index) {
  return index > 0 && sorted[index].race !== sorted[index - 1].race;
}