import crabIcon from '@iconify-icons/game-icons/crab';
import jellyfishIcon from '@iconify-icons/game-icons/jellyfish';
import nautilusIcon from '@iconify-icons/game-icons/nautilus-shell';
import octopusIcon from '@iconify-icons/game-icons/octopus';
import seahorseIcon from '@iconify-icons/game-icons/seahorse';

export const PLAYER_LOGOS = Object.freeze([
  { value: 'octopus', label: 'هشت‌پا', icon: octopusIcon },
  { value: 'crab', label: 'خرچنگ', icon: crabIcon },
  { value: 'jellyfish', label: 'عروس دریایی', icon: jellyfishIcon },
  { value: 'seahorse', label: 'اسب دریایی', icon: seahorseIcon },
  { value: 'nautilus', label: 'ناوتیلوس', icon: nautilusIcon },
]);

export function playerLogo(value, fallbackIndex = 0) {
  const matched = PLAYER_LOGOS.find((option) => option.value === value);
  if (matched) return matched;

  const normalizedIndex = Number.isInteger(fallbackIndex) ? fallbackIndex : 0;
  return PLAYER_LOGOS[((normalizedIndex % PLAYER_LOGOS.length) + PLAYER_LOGOS.length) % PLAYER_LOGOS.length];
}
