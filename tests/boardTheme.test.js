import assert from 'node:assert/strict';
import test from 'node:test';
import { loadBoardTheme, saveBoardTheme } from '../resources/js/boardTheme.js';

test('defaults to Abyss and restores valid themes saved to this browser', () => {
  const values = new Map();
  const storage = {
    getItem: (key) => values.get(key),
    setItem: (key, value) => values.set(key, value),
  };

  assert.equal(loadBoardTheme(storage), 'abyss');
  saveBoardTheme('captain', storage);
  assert.equal(loadBoardTheme(storage), 'captain');
  saveBoardTheme('navigator', storage);
  assert.equal(loadBoardTheme(storage), 'navigator');
  saveBoardTheme('unknown', storage);
  assert.equal(loadBoardTheme(storage), 'navigator');

  values.set('abyss:board-theme', 'unknown');
  assert.equal(loadBoardTheme(storage), 'abyss');
});

test('falls back to Abyss when storage is blocked', () => {
  const storage = {
    getItem() { throw new Error('blocked'); },
    setItem() { throw new Error('blocked'); },
  };

  assert.equal(loadBoardTheme(storage), 'abyss');
  assert.doesNotThrow(() => saveBoardTheme('captain', storage));
});
