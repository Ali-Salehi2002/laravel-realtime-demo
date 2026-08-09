<!-- resources/js/Components/LocationZoomOverlay.vue — new file -->
<script setup>
import { Icon } from '@iconify/vue';

defineProps({ locationDef: { type: Object, required: true } });
const emit = defineEmits(['close']);
</script>

<template>
  <div class="overlay-backdrop" @click.self="emit('close')">
    <div class="overlay-panel">
      <div v-if="locationDef.image_path" class="location-art">
        <img :src="locationDef.image_path" :alt="locationDef.name_fa">
        <span class="location-mark"><Icon icon="mdi:map-marker-radius-outline" /></span>
      </div>
      <span v-else class="location-mark"><Icon icon="mdi:map-marker-radius-outline" /></span>
      <p class="zoom-name">{{ locationDef.name_fa }}</p>
      <p class="zoom-desc">{{ locationDef.description_fa }}</p>
      <button class="btn-outline" @click="emit('close')"><Icon icon="mdi:close" /> بستن</button>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop {
  position: fixed;
  inset: 0;
  z-index: 140;

  display: grid;
  place-items: center;

  padding: 1rem;

  background:
    radial-gradient(
      circle at 50% 35%,
      color-mix(in srgb, var(--color-teal) 8%, transparent),
      transparent 42%
    ),
    rgba(3, 8, 13, 0.86);

  backdrop-filter: blur(6px);
}

.overlay-panel {
  position: relative;

  width: min(92vw, 560px);
  max-height: 88dvh;
  overflow-y: auto;

  padding: clamp(1.25rem, 3vw, 2rem);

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
        var(--color-abyss) 91%,
        var(--color-trench)
      )
    );

  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.04),
    0 24px 70px rgba(0, 0, 0, 0.52),
    0 0 28px color-mix(
      in srgb,
      var(--color-teal) 8%,
      transparent
    );

  font-family: var(--font-fa);
  text-align: center;
}

.overlay-panel::before {
  content: "";

  display: block;

  width: 46px;
  height: 3px;

  margin: 0 auto 1rem;

  border-radius: 999px;

  background: linear-gradient(
    90deg,
    transparent,
    var(--color-teal),
    transparent
  );
}

.zoom-name {
  margin: 0 0 0.85rem;

  color: var(--color-pearl);
  font-family: var(--font-display);
  font-size: clamp(1.1rem, 2.5vw, 1.35rem);
  font-weight: 700;
}

.zoom-desc {
  margin: 0 0 1.5rem;
  padding: 0.85rem 1rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-teal) 24%,
    var(--color-current)
  );
  border-radius: 10px;

  background: color-mix(
    in srgb,
    var(--color-teal) 5%,
    var(--color-abyss)
  );

  color: var(--color-teal);
  font-size: clamp(0.78rem, 1.5vw, 0.88rem);
  line-height: 1.9;
  text-align: right;
}

.btn-outline {
  min-width: 110px;
  min-height: 38px;

  padding: 0.45rem 1rem;

  border: 1px solid var(--color-teal);
  border-radius: 8px;

  background: color-mix(
    in srgb,
    var(--color-teal) 4%,
    transparent
  );

  color: var(--color-teal);
  font-family: var(--font-fa);
  font-size: 0.78rem;
  font-weight: 600;

  cursor: pointer;

  transition:
    transform 150ms ease,
    background 150ms ease,
    box-shadow 150ms ease;
}

.btn-outline:hover {
  background: color-mix(
    in srgb,
    var(--color-teal) 12%,
    transparent
  );

  transform: translateY(-2px);

  box-shadow: 0 8px 20px color-mix(
    in srgb,
    var(--color-teal) 14%,
    transparent
  );
}

@media (max-width: 560px) {
  .overlay-backdrop {
    align-items: end;
    padding: 0;
  }

  .overlay-panel {
    width: 100%;
    max-height: 92dvh;

    padding: 1.2rem;

    border-right: none;
    border-bottom: none;
    border-left: none;
    border-radius: 16px 16px 0 0;
  }
}

.location-art {
  position: relative;
  aspect-ratio: 16 / 9;
  margin: 0 0 1rem;
  overflow: hidden;
  border: 1px solid rgba(77, 229, 208, .28);
  border-radius: 11px;
  background: var(--color-abyss);
  box-shadow: 0 14px 30px rgba(0, 0, 0, .3);
}

.location-art::after {
  content: "";
  position: absolute;
  inset: 0;
  background: linear-gradient(180deg, transparent 54%, rgba(1, 8, 12, .68));
  pointer-events: none;
}

.location-art img {
  width: 100%;
  height: 100%;
  display: block;
  object-fit: cover;
}

.location-art .location-mark {
  position: absolute;
  z-index: 1;
  right: .7rem;
  bottom: .7rem;
  margin: 0;
  background: rgba(2, 11, 16, .82);
  backdrop-filter: blur(5px);
}

/* Board 2.0 */
.overlay-backdrop { background:rgba(0,7,11,.84); backdrop-filter:blur(12px); }
.overlay-panel { border-color:rgba(77,229,208,.5); background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),radial-gradient(circle at 50% 0%,rgba(77,229,208,.07),transparent 38%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); box-shadow:0 30px 90px rgba(0,0,0,.68),inset 0 1px rgba(255,255,255,.04); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.location-mark { width:42px; height:42px; display:grid; place-items:center; margin:0 auto .7rem; border:1px solid rgba(217,168,78,.35); border-radius:10px; background:rgba(217,168,78,.06); color:var(--color-amber-bright); }
.location-mark svg { width:23px; height:23px; }
.btn-outline { display:inline-flex; align-items:center; justify-content:center; gap:.3rem; background:rgba(77,229,208,.045); }
</style>
