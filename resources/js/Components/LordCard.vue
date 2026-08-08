<script setup>
import { Icon } from '@iconify/vue';
import { computed } from 'vue';

const props = defineProps({
  name_fa: String,
  image_path: { type: String, default: null },
  mandatory_race: { type: String, default: null },
  required_race_count: Number,
  min_total_value: Number,
  influence_points: Number,
  key_count: Number,
});

const guildColor = computed(() => (props.mandatory_race ? `var(--race-${props.mandatory_race})` : 'var(--color-amber)'));
const guildIcon = computed(() => {
  const map = {
    octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse',
    jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell',
  };
  return props.mandatory_race ? map[props.mandatory_race] : 'mdi:crown';
});
</script>

<template>
  <div class="lord-card" :class="{ 'has-image': image_path }" :style="{ '--guild-glow': guildColor }">
    <img
      v-if="image_path"
      class="lord-image"
      :src="image_path"
      alt=""
      loading="lazy"
      decoding="async"
    />
    <span class="card-ornament" aria-hidden="true" />
    <div class="lord-header">
      <Icon :icon="guildIcon" width="18" height="18" :style="{ color: guildColor }" />
      <span class="lord-name">{{ name_fa }}</span>
    </div>
    <div class="lord-cost">
      <span>{{ min_total_value }}</span>
      <span>{{ required_race_count }} نژاد</span>
    </div>
    <div class="lord-footer">
      <span class="lord-points">{{ influence_points }} امتیاز</span>
      <span v-if="key_count > 0" class="lord-keys">
        <Icon icon="mdi:key" width="13" height="13" /> {{ key_count }}
      </span>
    </div>
  </div>
</template>

<style scoped>
.lord-card {
  container-type: inline-size;
  --card-border: var(
    --guild-glow,
    var(--color-current)
  );

  position: relative;

  width: 96px;
  min-width: 0;
  min-height: 132px;
  aspect-ratio: 108 / 150;
  overflow: hidden;

  display: grid;
  grid-template-rows: auto minmax(0, 1fr) auto;
  gap: 0.42rem;

  padding: clamp(0.38rem, 0.8vw, 0.52rem);

  border: 1px solid color-mix(
    in srgb,
    var(--card-border) 78%,
    var(--color-current)
  );
  border-radius: 10px;

  background:
    radial-gradient(
      circle at 20% 0%,
      color-mix(
        in srgb,
        var(--card-border) 12%,
        transparent
      ),
      transparent 42%
    ),
    linear-gradient(
      155deg,
      color-mix(
        in srgb,
        var(--color-trench) 94%,
        var(--card-border) 6%
      ),
      #020b10
    );

  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.035),
    0 0 10px color-mix(
      in srgb,
      var(--card-border) 18%,
      transparent
    );

  color: var(--color-pearl);
  font-family: var(--font-fa);
}
.card-ornament { position:absolute; inset:5px; z-index:2; border:1px solid color-mix(in srgb,var(--card-border) 12%,transparent); border-radius:6px; pointer-events:none; }

.lord-image {
  position: absolute;
  inset: 0;
  z-index: 0;

  width: 100%;
  height: 100%;

  object-fit: cover;
  object-position: center top;

  filter: saturate(0.88) contrast(1.04);
}

.lord-card.has-image::after {
  content: "";

  position: absolute;
  inset: 0;
  z-index: 1;

  background:
    linear-gradient(180deg, rgba(1, 9, 14, 0.9) 0%, rgba(1, 9, 14, 0.18) 35%, rgba(1, 9, 14, 0.28) 57%, rgba(1, 9, 14, 0.94) 100%),
    linear-gradient(90deg, rgba(1, 9, 14, 0.34), transparent 24%, transparent 76%, rgba(1, 9, 14, 0.34));

  pointer-events: none;
}

.lord-header,
.lord-cost,
.lord-footer {
  position: relative;
  z-index: 2;
}

.lord-card::before {
  content: "";

  position: absolute;
  top: 0;
  right: 12%;
  left: 12%;

  height: 2px;
  z-index: 3;

  background: linear-gradient(
    90deg,
    transparent,
    var(--card-border),
    transparent
  );

  opacity: 0.9;
}

.lord-header {
  min-width: 0;

  display: flex;
  align-items: center;
  gap: 0.34rem;

  padding-bottom: 0.34rem;

  border-bottom: 1px solid color-mix(
    in srgb,
    var(--card-border) 20%,
    var(--color-current)
  );
}

.lord-header :deep(svg) {
  flex: 0 0 auto;
  filter: drop-shadow(
    0 0 4px
    color-mix(
      in srgb,
      var(--card-border) 45%,
      transparent
    )
  );
}

.lord-name {
  min-width: 0;
  overflow: hidden;

  color: var(--color-pearl);
  font-size: clamp(0.65rem, 0.9vw, 0.78rem);
  font-weight: 600;
  line-height: 1.35;

  text-overflow: ellipsis;
  white-space: nowrap;
}

.lord-cost {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.3rem;

  align-self: center;

  color: var(--color-pearl-dim);
  font-family: var(--font-mono);
  font-size: clamp(0.57rem, 0.75vw, 0.68rem);
}

.lord-cost span {
  display: inline-flex;
  align-items: center;
  justify-content: center;

  min-height: 21px;
  padding: 0.13rem 0.3rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 82%,
    transparent
  );
  border-radius: 6px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 72%,
    transparent
  );

  white-space: nowrap;
}

.lord-cost span:first-child {
  color: var(--color-amber);
  font-weight: 700;
}

.lord-footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.28rem;

  padding-top: 0.34rem;

  border-top: 1px solid color-mix(
    in srgb,
    var(--card-border) 20%,
    var(--color-current)
  );

  font-size: clamp(0.57rem, 0.75vw, 0.69rem);
}

.lord-points {
  overflow: hidden;

  color: var(--color-teal);

  text-overflow: ellipsis;
  white-space: nowrap;
}

.lord-keys {
  flex: 0 0 auto;

  display: inline-flex;
  align-items: center;
  gap: 0.12rem;

  min-height: 21px;
  padding: 0.1rem 0.28rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-amber) 35%,
    transparent
  );
  border-radius: 999px;

  background: color-mix(
    in srgb,
    var(--color-amber) 7%,
    transparent
  );

  color: var(--color-amber);
  font-family: var(--font-mono);
}

.lord-keys :deep(svg) {
  flex: 0 0 auto;
}

@container (max-width: 72px) {
  .lord-card {
    gap: 0.24rem;
    padding: 0.3rem;
  }

  .lord-header {
    gap: 0.2rem;
    padding-bottom: 0.2rem;
  }

  .lord-name {
    font-size: 0.58rem;
  }

  .lord-cost,
  .lord-footer {
    font-size: 0.52rem;
  }
}
</style>
