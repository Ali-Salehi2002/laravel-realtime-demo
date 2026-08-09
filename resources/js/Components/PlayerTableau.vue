<script setup>
import LordCard from './LordCard.vue';

defineProps({
  seatPublic: { type: Object, required: true },
  lordDefs: { type: Object, required: true },
  locationDefs: { type: Object, required: true },
});
defineEmits(['zoom-lord', 'zoom-location']);
</script>

<template>
  <div class="tableau">
    <div v-if="seatPublic.recruited_lords.length" class="tableau-row lords-row">
      <div
        v-for="rl in seatPublic.recruited_lords" :key="rl.instance_id"
        class="lord-wrap" :class="rl.status"
        @click.stop="$emit('zoom-lord', rl.lord_slug)"
      >
        <LordCard v-bind="lordDefs[rl.lord_slug] || { name_fa: rl.lord_slug }" />
        <span v-if="rl.status !== 'free'" class="status-tag">{{ rl.status === 'covered' ? 'پوشیده' : 'غیرفعال' }}</span>
      </div>
    </div>
    <div v-if="seatPublic.controlled_locations.length" class="tableau-row">
      <span
        v-for="slug in seatPublic.controlled_locations" :key="slug"
        class="loc-chip" @click.stop="$emit('zoom-location', slug)"
      >
        <img
          v-if="locationDefs[slug]?.image_path"
          :src="locationDefs[slug].image_path"
          alt=""
          loading="lazy"
        >
        <b>{{ locationDefs[slug]?.name_fa || slug }}</b>
      </span>
    </div>
    <p v-if="!seatPublic.recruited_lords.length && !seatPublic.controlled_locations.length" class="empty-note">
      هنوز چیزی ندارد
    </p>
  </div>
</template>

<style scoped>
.tableau {
  width: 100%;
  min-width: 0;
  min-height: 0;
  height: 100%;
  overflow: hidden;

  display: flex;
  flex-direction: column;
  justify-content:flex-start;
  gap:.34rem;

  font-family: var(--font-fa);
}

.tableau-row {
  min-width: 0;
  min-height: 0;

  display: flex;
  align-items: center;
  gap: 0.32rem;

  overflow: hidden;
}

.lords-row {
  flex: 1 1 auto;
  align-items: center;
  overflow: visible;
  padding: 10px;
}

/* =========================================================
   RECRUITED LORDS
   ========================================================= */

.lord-wrap {
  position: relative;
  flex: 1 1 116px;

  width: 116px;
  min-width: 0;
  max-width: 116px;
  aspect-ratio: 108 / 150;

  overflow: visible;

  border: 1px solid transparent;
  border-radius: 7px;

  cursor: pointer;

  transition:
    border-color 150ms ease,
    box-shadow 150ms ease;
}

.lord-wrap :deep(.lord-card) {
  width: 100% !important;
  height: 100% !important;
  min-height: 0 !important;
  max-width: 100%;
  max-height: 100%;
}

.lord-wrap:hover {
  z-index: 3;

  border-color: color-mix(
    in srgb,
    var(--color-teal) 50%,
    transparent
  );

  box-shadow:
    0 0 8px color-mix(
      in srgb,
      var(--color-teal) 30%,
      transparent
    ),
    0 0 20px color-mix(
      in srgb,
      var(--color-teal) 20%,
      transparent
    );
}

.lord-wrap.covered,
.lord-wrap.disabled {
  opacity: 0.48;
  filter: grayscale(0.3);
}

.lord-wrap.covered:hover,
.lord-wrap.disabled:hover {
  opacity: 0.7;
}

.status-tag {
  position: absolute;
  right: 2px;
  bottom: 2px;
  left: 2px;

  overflow: hidden;

  padding: 1px 2px;

  border: 1px solid color-mix(
    in srgb,
    var(--color-amber) 30%,
    transparent
  );
  border-radius: 4px;

  background: rgba(5, 10, 15, 0.88);
  color: var(--color-amber);

  font-size: clamp(0.48rem, 0.55vw, 0.58rem);
  line-height: 1.3;
  text-align: center;
  text-overflow: ellipsis;
  white-space: nowrap;

  pointer-events: none;
}

/* =========================================================
   CONTROLLED LOCATIONS
   ========================================================= */

.loc-chip {
  min-width: 0;
  max-width: 150px;
  overflow: hidden;

  display: inline-flex;
  align-items: center;

  padding: 0.16rem 0.28rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-teal) 60%,
    var(--color-current)
  );
  border-radius:6px;

  background:rgba(77,229,208,.045);

  color: var(--color-teal);
  font-size: clamp(0.58rem, 0.67vw, 0.7rem);

  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;

  transition:
    background 150ms ease,
    border-color 150ms ease,
    color 150ms ease,
    transform 150ms ease;
}

.loc-chip img { width:30px; height:21px; flex:0 0 auto; border-radius:3px; object-fit:cover; filter:saturate(.8) brightness(.8); }
.loc-chip b { min-width:0; overflow:hidden; padding-inline:.2rem; font:inherit; text-overflow:ellipsis; white-space:nowrap; }

.loc-chip:hover {
  border-color: var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 12%,
    transparent
  );

  color: var(--color-pearl);
  transform: translateY(-1px);
}

.loc-chip:hover img { filter:saturate(1) brightness(1); }

/* =========================================================
   EMPTY STATE
   ========================================================= */

.empty-note {
  margin: auto;

  color: var(--color-pearl-dim);
  font-size: 0.7rem;
  opacity: 0.65;
  text-align: center;
}

/* =========================================================
   COMPACT SCREENS
   ========================================================= */

@media (max-width: 1100px), (max-height: 760px) {
  .tableau {
    gap: 0.25rem;
  }

  .tableau-row {
    gap: 0.22rem;
  }

  .lord-wrap {
    flex-basis: clamp(62px, 6vw, 72px);
    min-width: 62px;
    max-width: 72px;
  }

  .loc-chip {
    max-width: 110px;
    padding: 0.14rem 0.4rem;
    font-size: 0.6rem;
  }
}
</style>
