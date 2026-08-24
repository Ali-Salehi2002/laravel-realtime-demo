import { readonly, ref } from 'vue';

const fallbackDefinitions = {
  octopus: {
    slug: 'octopus',
    name_fa: 'اختاپوس',
    image_path: '/allys/ChatGPT Image Aug 11, 2026, 05_03_22 PM.webp',
  },
  crab: {
    slug: 'crab',
    name_fa: 'خرچنگ',
    image_path: '/allys/ChatGPT Image Aug 11, 2026, 05_00_47 PM.webp',
  },
  seahorse: {
    slug: 'seahorse',
    name_fa: 'اسب دریایی',
    image_path: '/allys/ChatGPT Image Aug 11, 2026, 05_17_26 PM.webp',
  },
  jellyfish: {
    slug: 'jellyfish',
    name_fa: 'عروس دریایی',
    image_path: '/allys/ChatGPT Image Aug 11, 2026, 05_14_09 PM.webp',
  },
  nautilus: {
    slug: 'nautilus',
    name_fa: 'صدف‌پوش',
    image_path: '/allys/nautilus-guardian.webp',
  },
};

const allyDefinitions = ref(fallbackDefinitions);
let pendingRequest = null;

export function loadAllyDefinitions() {
  if (!pendingRequest) {
    pendingRequest = fetch('/ally-definitions', {
      headers: { Accept: 'application/json' },
    })
      .then((response) => {
        if (!response.ok) throw new Error(`Unable to load ally definitions (${response.status})`);
        return response.json();
      })
      .then((definitions) => {
        allyDefinitions.value = { ...fallbackDefinitions, ...definitions };
        return allyDefinitions.value;
      })
      .catch(() => fallbackDefinitions);
  }

  return pendingRequest;
}

export function useAllyDefinitions() {
  loadAllyDefinitions();

  return { allyDefinitions: readonly(allyDefinitions) };
}
