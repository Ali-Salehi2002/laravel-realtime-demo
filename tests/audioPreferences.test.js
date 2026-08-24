import test from 'node:test';
import assert from 'node:assert/strict';
import {
  AUDIO_PREFERENCE_KEYS,
  loadAudioPreferences,
  saveAudioPreference,
} from '../resources/js/audioPreferences.js';

function fakeStorage(initial = {}) {
  const values = new Map(Object.entries(initial));

  return {
    getItem(key) { return values.has(key) ? values.get(key) : null; },
    setItem(key, value) { values.set(key, value); },
  };
}

test('audio preferences enable music and effects independently by default', () => {
  assert.deepEqual(loadAudioPreferences(fakeStorage()), { effects: true, music: true });
});

test('audio preferences preserve separate muted channels', () => {
  const storage = fakeStorage({
    [AUDIO_PREFERENCE_KEYS.effects]: 'off',
    [AUDIO_PREFERENCE_KEYS.music]: 'on',
  });

  assert.deepEqual(loadAudioPreferences(storage), { effects: false, music: true });

  assert.equal(saveAudioPreference('music', false, storage), true);
  assert.deepEqual(loadAudioPreferences(storage), { effects: false, music: false });
});

test('audio preferences tolerate unavailable browser storage', () => {
  const storage = {
    getItem() { throw new Error('blocked'); },
    setItem() { throw new Error('blocked'); },
  };

  assert.deepEqual(loadAudioPreferences(storage), { effects: true, music: true });
  assert.equal(saveAudioPreference('effects', false, storage), false);
  assert.equal(saveAudioPreference('unknown', false, storage), false);
});
