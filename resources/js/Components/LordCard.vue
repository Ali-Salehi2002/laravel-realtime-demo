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
  <article
    class="lord-card"
    :style="{ '--guild-color': guildColor }"
    :aria-label="name_fa"
  >
    <div class="lord-artwork">
      <img
        v-if="image_path"
        class="lord-image"
        :src="image_path"
        alt=""
        loading="lazy"
        decoding="async"
      />
      <div v-else class="artwork-placeholder" aria-hidden="true">
        <Icon :icon="guildIcon" />
      </div>

      <span class="guild-medallion" title="نژاد الزامی">
        <Icon :icon="guildIcon" />
      </span>

      <span
        v-if="influence_points !== undefined && influence_points !== null"
        class="influence-badge"
        title="امتیاز نفوذ"
      >
        <Icon icon="mdi:star-four-points" />
        <b>{{ influence_points }}</b>
      </span>
    </div>

    <div class="lord-information">
      <strong class="lord-name" :title="name_fa">{{ name_fa }}</strong>

      <div
        v-if="required_race_count !== undefined || min_total_value !== undefined || key_count > 0"
        class="lord-requirements"
      >
        <span
          v-if="required_race_count !== undefined && required_race_count !== null"
          class="requirement"
          title="تعداد نژادهای متفاوت مورد نیاز"
        >
          <Icon :icon="guildIcon" />
          <b>{{ required_race_count }}</b>
        </span>

        <i v-if="required_race_count !== undefined && min_total_value !== undefined" aria-hidden="true" />

        <span
          v-if="min_total_value !== undefined && min_total_value !== null"
          class="requirement total-value"
          title="حداقل مجموع ارزش متحدان"
        >
          <small>Σ</small>
          <b>{{ min_total_value }}</b>
        </span>

        <template v-if="key_count > 0">
          <i v-if="required_race_count !== undefined || min_total_value !== undefined" aria-hidden="true" />
          <span class="requirement key-count" title="تعداد کلیدها">
            <Icon icon="mdi:key" />
            <b>{{ key_count }}</b>
          </span>
        </template>
      </div>
    </div>
  </article>
</template>

<style scoped>
.lord-card {
  container-type: inline-size;

  position: relative;

  width: 120px;
  min-width: 0;
  min-height: 167px;
  aspect-ratio: 108 / 150;
  overflow: hidden;

  display: grid;
  grid-template-rows: minmax(0, 1fr) auto;

  border: 1px solid color-mix(in srgb, var(--guild-color) 72%, #527076);
  border-radius: 10px;

  background: #041017;
  box-shadow:
    0 8px 18px rgba(0, 0, 0, 0.34),
    0 0 12px color-mix(in srgb, var(--guild-color) 12%, transparent),
    inset 0 0 0 1px rgba(255, 255, 255, 0.025);

  color: var(--color-pearl);
  font-family: var(--font-fa);

  isolation: isolate;

  transition: border-color 180ms ease, box-shadow 180ms ease;
}

.lord-card:hover {
  border-color: color-mix(in srgb, var(--guild-color) 92%, #dffcf6);
  box-shadow:
    0 8px 18px rgba(0, 0, 0, 0.34),
    0 0 8px color-mix(in srgb, var(--guild-color) 38%, transparent),
    0 0 22px color-mix(in srgb, var(--guild-color) 24%, transparent),
    inset 0 0 12px color-mix(in srgb, var(--guild-color) 7%, transparent);
}

.lord-card::before {
  content: "";

  position: absolute;
  inset: 0;
  z-index: 4;

  border: 1px solid rgba(255, 255, 255, 0.06);
  border-radius: inherit;

  pointer-events: none;
}

.lord-artwork {
  position: relative;
  min-height: 0;
  overflow: hidden;

  background:
    radial-gradient(circle at 50% 30%, color-mix(in srgb, var(--guild-color) 18%, transparent), transparent 56%),
    #071923;
}

.lord-artwork::after {
  content: "";

  position: absolute;
  inset: auto 0 0;
  z-index: 1;

  height: 32%;

  background: linear-gradient(transparent, rgba(2, 12, 17, 0.42));

  pointer-events: none;
}

.lord-image {
  width: 100%;
  height: 100%;

  display: block;

  object-fit: cover;
  object-position: center 18%;

  filter: saturate(0.96) contrast(1.04);
}

.artwork-placeholder {
  width: 100%;
  height: 100%;

  display: grid;
  place-items: center;

  color: color-mix(in srgb, var(--guild-color) 65%, transparent);
}

.artwork-placeholder :deep(svg) {
  width: 42%;
  height: 42%;
}

.guild-medallion,
.influence-badge {
  position: absolute;
  top: 5px;
  z-index: 2;

  display: inline-flex;
  align-items: center;
  justify-content: center;

  border: 1px solid rgba(255, 255, 255, 0.22);

  background: rgba(2, 12, 17, 0.82);
  box-shadow: 0 3px 9px rgba(0, 0, 0, 0.36);

  backdrop-filter: blur(5px);
}

.guild-medallion {
  right: 5px;

  width: 23px;
  height: 23px;

  border-color: color-mix(in srgb, var(--guild-color) 58%, rgba(255, 255, 255, 0.18));
  border-radius: 50%;

  color: var(--guild-color);
}

.guild-medallion :deep(svg) {
  width: 14px;
  height: 14px;
}

.influence-badge {
  left: 5px;
  gap: 2px;

  min-width: 25px;
  height: 21px;
  padding: 0 5px;

  border-color: rgba(224, 178, 83, 0.52);
  border-radius: 999px;

  color: #f2cc72;
  font: 700 9px var(--font-mono);
}

.influence-badge :deep(svg) {
  width: 9px;
  height: 9px;
}

.lord-information {
  position: relative;
  z-index: 3;

  display: grid;
  gap: 4px;

  padding: 6px 7px 7px;

  border-top: 1px solid color-mix(in srgb, var(--guild-color) 48%, #28454c);

  background:
    linear-gradient(90deg, color-mix(in srgb, var(--guild-color) 7%, transparent), transparent 48%),
    linear-gradient(180deg, #071921, #030d12);
  box-shadow: 0 -5px 14px rgba(1, 8, 12, 0.5);
}

.lord-name {
  min-width: 0;
  overflow: hidden;

  color: #eef5f2;
  font-size: clamp(0.58rem, 9.8cqw, 0.72rem);
  font-weight: 700;
  line-height: 1.25;
  text-align: center;
  text-overflow: ellipsis;
  text-shadow: 0 1px 2px rgba(0, 0, 0, 0.6);
  white-space: nowrap;
}

.lord-requirements {
  min-width: 0;

  display: flex;
  align-items: center;
  justify-content: center;
  gap: clamp(3px, 4cqw, 6px);

  direction: ltr;
}

.lord-requirements > i {
  width: 1px;
  height: 11px;
  flex: 0 0 auto;

  background: rgba(112, 150, 153, 0.28);
}

.requirement {
  min-width: 0;

  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 2px;

  color: #9bb6b6;
  font: 700 clamp(0.46rem, 7.8cqw, 0.58rem) var(--font-mono);
  white-space: nowrap;
}

.requirement :deep(svg) {
  width: clamp(9px, 11cqw, 12px);
  height: clamp(9px, 11cqw, 12px);

  color: var(--guild-color);
}

.requirement small {
  color: #759194;
  font: 600 0.9em Georgia, serif;
}

.total-value b {
  color: #d9e5e2;
}

.key-count,
.key-count :deep(svg) {
  color: #e0b85d;
}

@container (max-width: 78px) {
  .guild-medallion {
    width: 19px;
    height: 19px;
  }

  .guild-medallion :deep(svg) {
    width: 11px;
    height: 11px;
  }

  .influence-badge {
    min-width: 21px;
    height: 18px;
    padding: 0 4px;
    font-size: 7px;
  }

  .lord-information {
    gap: 2px;
    padding: 4px 4px 5px;
  }

  .lord-name {
    font-size: 0.5rem;
  }

  .lord-requirements {
    gap: 3px;
  }

  .requirement {
    font-size: 0.42rem;
  }

  .lord-requirements > i {
    height: 9px;
  }
}
</style>
