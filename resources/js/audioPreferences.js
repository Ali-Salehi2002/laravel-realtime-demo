export const AUDIO_PREFERENCE_KEYS = {
  effects: 'abyss:effects-sound',
  music: 'abyss:background-music',
};

export function loadAudioPreferences(storage) {
  try {
    if (storage === undefined) storage = globalThis.localStorage;
    return {
      effects: storage?.getItem(AUDIO_PREFERENCE_KEYS.effects) !== 'off',
      music: storage?.getItem(AUDIO_PREFERENCE_KEYS.music) !== 'off',
    };
  } catch {
    return { effects: true, music: true };
  }
}

export function saveAudioPreference(channel, enabled, storage) {
  const key = AUDIO_PREFERENCE_KEYS[channel];
  if (!key) return false;

  try {
    if (storage === undefined) storage = globalThis.localStorage;
    storage?.setItem(key, enabled ? 'on' : 'off');
    return true;
  } catch {
    return false;
  }
}
