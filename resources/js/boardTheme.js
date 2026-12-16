export const BOARD_THEMES = [
  { id: 'abyss', label: 'اعماق' },
  { id: 'captain', label: 'میز ناخدا' },
  { id: 'navigator', label: 'نقشهٔ دریانورد' },
];

const storageKey = 'abyss:board-theme';

function isBoardTheme(id) {
  return BOARD_THEMES.some((theme) => theme.id === id);
}

export function loadBoardTheme(storage) {
  try {
    const saved = (storage ?? globalThis.localStorage)?.getItem(storageKey);
    if (isBoardTheme(saved)) return saved;
  } catch {
    // The board can still change themes when browser storage is unavailable.
  }

  return BOARD_THEMES[0].id;
}

export function saveBoardTheme(id, storage) {
  if (!isBoardTheme(id)) return;

  try {
    (storage ?? globalThis.localStorage)?.setItem(storageKey, id);
  } catch {
    // Keep the current selection in the board for this visit.
  }
}
