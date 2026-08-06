<script setup>
import { Icon } from '@iconify/vue';
import { computed } from 'vue';
import LordCard from './LordCard.vue';

const props = defineProps({
  lordDef: { type: Object, required: true },
  canRecruit: { type: Boolean, default: false },
});
const emit = defineEmits(['close', 'recruit']);

const raceIcon = computed(() => {
  const map = { octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse', jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell' };
  return props.lordDef.mandatory_race ? map[props.lordDef.mandatory_race] : 'mdi:crown';
});
</script>

<template>
  <div class="overlay-backdrop" @click.self="emit('close')">
    <div class="overlay-panel">
      <div class="zoom-card"><LordCard v-bind="lordDef" /></div>
      <div class="zoom-details">
        <p class="zoom-name">{{ lordDef.name_fa }}</p>
        <p class="zoom-cost">
          نیاز: {{ lordDef.required_race_count }} نژاد
          <Icon v-if="lordDef.mandatory_race" :icon="raceIcon" width="14" height="14" style="vertical-align: middle" />
          — حداقل ارزش {{ lordDef.min_total_value }}
        </p>
        <p v-if="lordDef.ability?.text_fa" class="zoom-ability">{{ lordDef.ability.text_fa }}</p>
        <p v-else class="zoom-ability dim">این لرد قدرت ویژه‌ای ندارد</p>
      </div>
      <div class="overlay-actions">
        <button v-if="canRecruit" class="btn-amber" @click="emit('recruit')">استخدام</button>
        <button class="btn-outline" @click="emit('close')">بستن</button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop {
  position: fixed;
  inset: 0;
  z-index: 70;

  display: grid;
  place-items: center;

  padding: 1rem;

  background:
    radial-gradient(
      circle at 50% 35%,
      color-mix(in srgb, var(--color-teal) 8%, transparent),
      transparent 44%
    ),
    rgba(3, 8, 13, 0.87);

  backdrop-filter: blur(6px);
}

.overlay-panel {
  width: min(94vw, 560px);
  max-height: 92dvh;
  overflow-y: auto;

  display: grid;
  grid-template-columns: 175px minmax(0, 1fr);
  grid-template-areas:
    "card details"
    "actions actions";
  align-items: center;
  gap: 1.25rem;

  padding: clamp(1.15rem, 3vw, 1.75rem);

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 72%,
    var(--color-teal) 28%
  );
  border-radius: 16px;

  background:
    linear-gradient(
      145deg,
      color-mix(
        in srgb,
        var(--color-trench) 95%,
        var(--color-teal) 5%
      ),
      color-mix(
        in srgb,
        var(--color-abyss) 90%,
        var(--color-trench)
      )
    );

  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.04),
    0 25px 70px rgba(0, 0, 0, 0.55),
    0 0 30px color-mix(
      in srgb,
      var(--color-teal) 8%,
      transparent
    );

  font-family: var(--font-fa);
}

.zoom-card {
  grid-area: card;

  display: flex;
  align-items: center;
  justify-content: center;

  min-height: 225px;
  padding: 0.8rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 74%,
    transparent
  );
  border-radius: 12px;

  background:
    radial-gradient(
      circle,
      color-mix(
        in srgb,
        var(--color-teal) 8%,
        transparent
      ),
      transparent 65%
    ),
    color-mix(
      in srgb,
      var(--color-abyss) 58%,
      transparent
    );
}

.zoom-card :deep(.lord-card) {
  width: 126px !important;
  min-height: 175px !important;

  transform: none;
}

.zoom-details {
  grid-area: details;
  min-width: 0;
  text-align: right;
}

.zoom-name {
  margin: 0 0 0.5rem;

  color: var(--color-pearl);
  font-family: var(--font-display);
  font-size: clamp(1.1rem, 2.5vw, 1.4rem);
}

.zoom-cost {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 0.3rem;

  margin: 0 0 0.8rem;
  padding: 0.45rem 0.6rem;

  border: 1px solid var(--color-current);
  border-radius: 8px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 65%,
    transparent
  );

  color: var(--color-pearl-dim);
  font-family: var(--font-fa);
  font-size: 0.75rem;
  line-height: 1.7;
}

.zoom-ability {
  margin: 0;
  padding: 0.75rem 0.8rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-teal) 26%,
    var(--color-current)
  );
  border-radius: 9px;

  background: color-mix(
    in srgb,
    var(--color-teal) 5%,
    var(--color-abyss)
  );

  color: var(--color-teal);
  font-size: 0.82rem;
  line-height: 1.9;
}

.zoom-ability.dim {
  border-color: var(--color-current);

  background: color-mix(
    in srgb,
    var(--color-abyss) 70%,
    transparent
  );

  color: var(--color-pearl-dim);
}

.overlay-actions {
  grid-area: actions;

  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: 0.6rem;

  padding-top: 0.9rem;

  border-top: 1px solid var(--color-current);
}

.btn-amber,
.btn-outline {
  min-width: 105px;
  min-height: 38px;

  padding: 0.45rem 1rem;

  border-radius: 8px;

  font-family: var(--font-fa);
  font-size: 0.77rem;
  font-weight: 600;

  cursor: pointer;

  transition:
    transform 150ms ease,
    filter 150ms ease,
    background 150ms ease,
    box-shadow 150ms ease;
}

.btn-amber {
  border: 1px solid var(--color-amber);

  background: var(--color-amber);
  color: var(--color-abyss);

  box-shadow: 0 5px 14px color-mix(
    in srgb,
    var(--color-amber) 17%,
    transparent
  );
}

.btn-outline {
  border: 1px solid var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 4%,
    transparent
  );

  color: var(--color-teal);
}

.btn-amber:hover,
.btn-outline:hover {
  transform: translateY(-2px);
  filter: brightness(1.07);
}

.btn-outline:hover {
  background: color-mix(
    in srgb,
    var(--color-teal) 12%,
    transparent
  );
}

@media (max-width: 600px) {
  .overlay-backdrop {
    align-items: end;
    padding: 0;
  }

  .overlay-panel {
    width: 100%;
    max-height: 95dvh;

    grid-template-columns: 1fr;
    grid-template-areas:
      "card"
      "details"
      "actions";
    gap: 0.8rem;

    padding: 1rem;

    border-right: none;
    border-bottom: none;
    border-left: none;
    border-radius: 16px 16px 0 0;
  }

  .zoom-card {
    min-height: 180px;
  }

  .zoom-card :deep(.lord-card) {
    width: 108px !important;
    min-height: 150px !important;
  }

  .zoom-details {
    text-align: center;
  }

  .zoom-cost {
    justify-content: center;
  }

  .zoom-ability {
    text-align: right;
  }

  .overlay-actions {
    display: grid;
    grid-template-columns: 1fr 1fr;
  }

  .overlay-actions .btn-outline:only-child {
    grid-column: 1 / -1;
  }

  .btn-amber,
  .btn-outline {
    width: 100%;
    min-width: 0;
  }
}

/* Board 2.0 */
.overlay-backdrop { background:rgba(0,7,11,.84); backdrop-filter:blur(12px); }
.overlay-panel { border-color:rgba(77,229,208,.5); background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),radial-gradient(circle at 50% 0%,rgba(77,229,208,.07),transparent 38%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); box-shadow:0 30px 90px rgba(0,0,0,.68),inset 0 1px rgba(255,255,255,.04); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.zoom-card { border-color:rgba(70,128,132,.26); background:rgba(1,10,14,.44); }
.zoom-ability { border-color:rgba(70,128,132,.28); background:rgba(1,10,14,.5); }
.btn-amber { background:linear-gradient(135deg,#edc96f,#b97b2f); box-shadow:0 8px 20px rgba(185,123,47,.18); }
.btn-outline { background:rgba(77,229,208,.045); }
</style>
