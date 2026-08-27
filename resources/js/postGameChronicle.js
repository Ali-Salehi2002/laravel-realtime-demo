const CATEGORY_KEYS = ['lords', 'allies', 'monster_tokens', 'locations'];

function numeric(value) {
  const result = Number(value ?? 0);
  return Number.isFinite(result) ? result : 0;
}

function rowsFromScores(finalScores) {
  return Object.entries(finalScores ?? {})
    .filter(([, score]) => score && typeof score === 'object')
    .map(([seatIndex, score]) => ({ seatIndex: Number(seatIndex), ...score }))
    .sort((left, right) => (
      numeric(right.total) - numeric(left.total)
      || numeric(right.pearls) - numeric(left.pearls)
      || numeric(right.highest_single_lord) - numeric(left.highest_single_lord)
      || left.seatIndex - right.seatIndex
    ));
}

function itemCount(row, key) {
  const items = row?.breakdown?.[key];
  return Array.isArray(items) ? items.length : 0;
}

function allyCount(row) {
  const races = row?.breakdown?.allies;
  if (!Array.isArray(races)) return 0;
  return races.reduce((total, race) => total + numeric(race?.card_count ?? race?.values?.length), 0);
}

function makeAward(rows, key, valueForRow) {
  const contenders = rows.map((row) => ({
    seatIndex: row.seatIndex,
    value: numeric(valueForRow(row)),
  }));
  const highest = Math.max(0, ...contenders.map((item) => item.value));
  if (highest <= 0) return null;

  return {
    key,
    seat_indices: contenders
      .filter((item) => item.value === highest)
      .map((item) => item.seatIndex),
    value: highest,
  };
}

export function buildPostGameChronicle(finalScores, winnerSeat) {
  const rows = rowsFromScores(finalScores);
  const winner = rows.find((row) => row.seatIndex === Number(winnerSeat)) ?? rows[0] ?? null;
  const runnerUp = rows.find((row) => row.seatIndex !== winner?.seatIndex) ?? null;
  const winnerCategories = winner
    ? CATEGORY_KEYS.filter((key) => numeric(winner[key]) === Math.max(...CATEGORY_KEYS.map((item) => numeric(winner[item]))))
    : [];

  return {
    winner: winner ? {
      seat_index: winner.seatIndex,
      score: numeric(winner.total),
      margin: Math.max(0, numeric(winner.total) - numeric(runnerUp?.total)),
      runner_up_seat: runnerUp?.seatIndex ?? null,
      signature_categories: numeric(winner[winnerCategories[0]]) > 0 ? winnerCategories : [],
    } : null,
    stats: {
      players: rows.length,
      total_points: rows.reduce((total, row) => total + numeric(row.total), 0),
      lords: rows.reduce((total, row) => total + itemCount(row, 'lords'), 0),
      allies: rows.reduce((total, row) => total + allyCount(row), 0),
      monster_tokens: rows.reduce((total, row) => total + itemCount(row, 'monster_tokens'), 0),
      locations: rows.reduce((total, row) => total + itemCount(row, 'locations'), 0),
    },
    awards: [
      makeAward(rows, 'master_of_court', (row) => itemCount(row, 'lords')),
      makeAward(rows, 'alliance_builder', allyCount),
      makeAward(rows, 'monster_hunter', (row) => itemCount(row, 'monster_tokens')),
      makeAward(rows, 'realm_keeper', (row) => itemCount(row, 'locations')),
      makeAward(rows, 'pearl_baron', (row) => row.pearls),
    ].filter(Boolean),
  };
}
