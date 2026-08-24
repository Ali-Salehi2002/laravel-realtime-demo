<script setup>
import { computed } from 'vue';
import GameCard from './GameCard.vue';
import LordCard from './LordCard.vue';
import { isGroupStart, sortHand } from '../cardSort';

const props = defineProps({
  seatPublic: { type: Object, required: true },
  lordDefs: { type: Object, required: true },
  locationDefs: { type: Object, required: true },
  councilGain: { type: Object, default: null },
  lordChange: { type: Object, default: null },
  locationChange: { type: Object, default: null },
});
defineEmits(['zoom-lord', 'zoom-location']);

const sortedPublicHand = computed(() => sortHand(props.seatPublic.hand ?? []));
const gainedLordIds = computed(() => new Set(
  (props.lordChange?.gained ?? []).map((lord) => lord.instance_id),
));
const gainedLocationSlugs = computed(() => new Set(props.locationChange?.gained ?? []));

function lordWasJustGained(lord) {
  return gainedLordIds.value.has(lord.instance_id);
}

function locationWasJustGained(slug) {
  return gainedLocationSlugs.value.has(slug);
}

function cardSignature(card = {}) {
  return `${card.type ?? 'ally'}:${card.race ?? ''}:${card.value ?? ''}`;
}

const receivedCardCounts = computed(() => {
  const counts = new Map();
  for (const card of props.councilGain?.cards ?? []) {
    const signature = cardSignature(card);
    counts.set(signature, (counts.get(signature) ?? 0) + 1);
  }
  return counts;
});

function receivedFromCouncil(card, index) {
  const signature = cardSignature(card);
  const receivedCount = receivedCardCounts.value.get(signature) ?? 0;
  if (!receivedCount) return false;

  const occurrence = sortedPublicHand.value
    .slice(0, index + 1)
    .filter((candidate) => cardSignature(candidate) === signature)
    .length;
  return occurrence <= receivedCount;
}
</script>

<template>
  <div class="tableau">
    <div v-if="seatPublic.recruited_lords.length" class="tableau-row lords-row">
      <div
        v-for="rl in seatPublic.recruited_lords"
        :key="`${rl.instance_id}-${lordWasJustGained(rl) ? lordChange.id : 'steady'}`"
        class="lord-wrap"
        :class="[rl.status, { 'just-recruited': lordWasJustGained(rl) }]"
        @click.stop="$emit('zoom-lord', rl.lord_slug)"
      >
        <LordCard v-bind="lordDefs[rl.lord_slug] || { name_fa: rl.lord_slug }" />
        <span v-if="rl.status !== 'free'" class="status-tag">{{ rl.status === 'covered' ? 'پوشیده' : 'غیرفعال' }}</span>
      </div>
    </div>
    <div v-if="seatPublic.controlled_locations.length" class="tableau-row">
      <span
        v-for="slug in seatPublic.controlled_locations"
        :key="`${slug}-${locationWasJustGained(slug) ? locationChange.id : 'steady'}`"
        class="loc-chip"
        :class="{ 'just-controlled': locationWasJustGained(slug) }"
        @click.stop="$emit('zoom-location', slug)"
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
    <section
      v-if="seatPublic.hand?.length"
      class="public-hand-section"
      :class="{ 'without-lords': !seatPublic.recruited_lords.length }"
      aria-label="کارت‌های دست بازیکن"
    >
      <span class="hand-label">دست</span>
      <div class="public-hand-row">
        <span
          v-for="(card, index) in sortedPublicHand"
          :key="`${card.race}-${card.value}-${index}-${receivedFromCouncil(card, index) ? councilGain.id : 'steady'}`"
          class="public-hand-card"
          :class="{
            'group-start': isGroupStart(sortedPublicHand, index),
            'received-from-council': receivedFromCouncil(card, index),
          }"
        >
          <GameCard :race="card.race" :value="card.value" :type="card.type ?? 'ally'" />
        </span>
      </div>
    </section>
    <p v-if="!seatPublic.recruited_lords.length && !seatPublic.controlled_locations.length && !seatPublic.hand?.length" class="empty-note">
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
  flex: 1 1 0;
  align-items: stretch;
  overflow-x: auto;
  overflow-y: hidden;
  padding: 2px 2px 6px;
  overscroll-behavior-inline: contain;
  scrollbar-width: thin;
  scrollbar-color: rgba(77,229,208,.34) transparent;
}

.lords-row::-webkit-scrollbar { height:4px; }
.lords-row::-webkit-scrollbar-track { background:transparent; }
.lords-row::-webkit-scrollbar-thumb { border-radius:999px; background:rgba(77,229,208,.34); }

/* =========================================================
   RECRUITED LORDS
   ========================================================= */

.lord-wrap {
  position: relative;
  flex: 0 0 auto;

  width: auto;
  height: 100%;
  min-width: 0;
  max-width: none;
  max-height: 150px;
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

.lord-wrap.just-recruited {
  animation: lord-card-recruited .9s cubic-bezier(.16,.78,.22,1);
}

.lord-wrap.just-recruited::after {
  content:"";
  position:absolute;
  z-index:4;
  inset:-4px;
  border:1px solid rgba(225,190,112,.82);
  border-radius:10px;
  pointer-events:none;
  animation:lord-recruit-ring 1.05s ease-out forwards;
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
.loc-chip.just-controlled { animation:location-tile-controlled 1s cubic-bezier(.16,.76,.22,1); }

@keyframes lord-card-recruited {
  0% { opacity:0; transform:translateY(-24px) rotate(-5deg) scale(.72); filter:brightness(1.5) drop-shadow(0 0 0 rgba(225,190,112,0)); }
  42% { opacity:1; transform:translateY(3px) rotate(2deg) scale(1.09); filter:brightness(1.22) drop-shadow(0 0 12px rgba(225,190,112,.78)); }
  72% { transform:translateY(-1px) rotate(-1deg) scale(1.02); }
  100% { opacity:1; transform:none; filter:none; }
}

@keyframes lord-recruit-ring {
  0% { opacity:.95; transform:scale(.78); box-shadow:0 0 12px rgba(225,190,112,.7); }
  100% { opacity:0; transform:scale(1.22); box-shadow:0 0 28px rgba(225,190,112,0); }
}

@keyframes location-tile-controlled {
  0% { opacity:0; transform:perspective(180px) rotateX(-72deg) scale(.72); filter:brightness(1.6); }
  44% { opacity:1; transform:perspective(180px) rotateX(8deg) scale(1.1); border-color:#d9f8ef; box-shadow:0 0 14px rgba(77,229,208,.75); }
  72% { transform:perspective(180px) rotateX(-3deg) scale(1.02); }
  100% { opacity:1; transform:none; filter:none; }
}

/* =========================================================
   PUBLIC HAND
   ========================================================= */

.public-hand-section {
  min-width:0;
  min-height:78px;
  flex:0 0 78px;
  display:grid;
  grid-template-columns:auto minmax(0,1fr);
  align-items:center;
  gap:6px;
  padding-top:5px;
  border-top:1px solid rgba(77,229,208,.22);
}

.public-hand-section.without-lords {
  min-height:0;
  flex:1 1 72px;
}

.hand-label {
  color:#668589;
  font-size:.56rem;
  line-height:1.2;
  white-space:nowrap;
}

.public-hand-row {
  min-width:0;
  height:72px;
  display:flex;
  align-items:flex-start;
  gap:5px;
  overflow-x:auto;
  overflow-y:hidden;
  padding:4px 2px 5px;
  direction:rtl;
  overscroll-behavior-inline:contain;
  scrollbar-width:thin;
  scrollbar-color:rgba(77,229,208,.34) transparent;
}

.public-hand-row::-webkit-scrollbar { height:4px; }
.public-hand-row::-webkit-scrollbar-track { background:transparent; }
.public-hand-row::-webkit-scrollbar-thumb { border-radius:999px; background:rgba(77,229,208,.34); }

.public-hand-section.without-lords .public-hand-row {
  height:100%;
  min-height:0;
  padding-block:9px 6px;
}

.public-hand-card {
  width:42px;
  height:auto;
  flex:0 0 42px;
  aspect-ratio:5 / 7;
  display:block;
  filter:drop-shadow(0 3px 4px rgba(0,0,0,.42));
}

.public-hand-card.group-start { margin-inline-start:5px; }
.public-hand-card.received-from-council { animation:council-card-arrive .72s cubic-bezier(.18,.78,.28,1); }

.public-hand-section.without-lords .public-hand-card {
  width:auto;
  height:min(58px, calc(100% - 15px));
  flex-basis:auto;
}

.public-hand-card :deep(.card) { width:100% !important; height:100% !important; padding:0 !important; border-radius:5px; }
.public-hand-card :deep(.card-rim) { inset:2px; border-radius:3px; }
.public-hand-card :deep(.value) { top:2px; right:2px; width:16px; font-size:9px; }

@keyframes council-card-arrive {
  0% { opacity:0; transform:translateY(-15px) scale(.76) rotate(-5deg); filter:drop-shadow(0 0 0 rgba(77,229,208,0)); }
  45% { opacity:1; transform:translateY(2px) scale(1.08) rotate(2deg); filter:drop-shadow(0 0 10px rgba(77,229,208,.75)); }
  72% { transform:translateY(-1px) scale(1.02) rotate(-1deg); }
  100% { opacity:1; transform:none; filter:drop-shadow(0 3px 4px rgba(0,0,0,.42)); }
}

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

  .lord-wrap { max-height:100px; }

  .loc-chip {
    max-width: 110px;
    padding: 0.14rem 0.4rem;
    font-size: 0.6rem;
  }

  .public-hand-section { min-height:70px; flex-basis:70px; gap:4px; }
  .public-hand-row { height:64px; gap:4px; }
  .public-hand-card { width:37px; flex-basis:37px; }
  .public-hand-section.without-lords { min-height:0; flex-basis:64px; }
  .public-hand-section.without-lords .public-hand-card { width:auto; height:min(51px, calc(100% - 15px)); flex-basis:auto; }
}

@media (max-height: 720px) {
  .tableau { gap:3px; }
  .lords-row { padding-bottom:2px; scrollbar-width:none; }
  .lords-row::-webkit-scrollbar,.public-hand-row::-webkit-scrollbar { display:none; }
  .public-hand-section { min-height:50px; flex-basis:50px; gap:3px; padding-top:2px; }
  .public-hand-row { height:44px; gap:3px; padding:2px; scrollbar-width:none; }
  .public-hand-card { width:30px; flex-basis:30px; }
  .public-hand-section.without-lords { min-height:0; flex-basis:44px; }
  .public-hand-section.without-lords .public-hand-card { height:min(40px, calc(100% - 4px)); }
  .lord-wrap { max-height:90px; }
}

@media (max-height: 520px) {
  .tableau { gap:2px; }
  .tableau-row { gap:2px; }
  .lords-row { padding-block:1px; }
  .public-hand-section { min-height:38px; flex-basis:38px; padding-top:1px; }
  .public-hand-row { height:34px; padding:1px; }
  .public-hand-card { width:23px; flex-basis:23px; }
  .public-hand-section.without-lords { flex-basis:34px; }
  .public-hand-section.without-lords .public-hand-card { height:min(31px, calc(100% - 2px)); }
  .lord-wrap { max-height:64px; }
  .loc-chip { padding:.08rem .25rem; font-size:.56rem; }
  .loc-chip img { width:22px; height:16px; }
}

@media (prefers-reduced-motion: reduce) {
  .public-hand-card.received-from-council,
  .lord-wrap.just-recruited,
  .lord-wrap.just-recruited::after,
  .loc-chip.just-controlled { animation:none !important; }
}
</style>
