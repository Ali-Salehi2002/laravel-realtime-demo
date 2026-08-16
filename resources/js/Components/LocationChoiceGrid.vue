<script setup>
import { Icon } from '@iconify/vue';

const props = defineProps({
  slugs: { type: Array, default: () => [] },
  selectedSlug: { type: String, default: null },
  locationDefs: { type: Object, required: true },
  busy: { type: Boolean, default: false },
});

const emit = defineEmits(['select', 'info']);

function locationName(slug) {
  return props.locationDefs[slug]?.name_fa || slug;
}
</script>

<template>
  <div class="location-choice-grid">
    <article
      v-for="slug in slugs"
      :key="slug"
      class="location-choice-card"
      :class="{ selected: selectedSlug === slug }"
    >
      <button
        class="location-choice-select"
        type="button"
        :aria-label="`انتخاب منطقه ${locationName(slug)}`"
        :aria-pressed="selectedSlug === slug"
        :disabled="busy"
        @click="emit('select', slug)"
      >
        <span class="location-choice-visual">
          <img
            v-if="locationDefs[slug]?.image_path"
            :src="locationDefs[slug].image_path"
            alt=""
            loading="lazy"
          >
          <span v-else class="location-choice-fallback"><Icon icon="mdi:island-variant" /></span>
        </span>
        <strong class="location-choice-name">{{ locationName(slug) }}</strong>
        <span class="location-choice-state" aria-hidden="true">
          <Icon :icon="selectedSlug === slug ? 'mdi:check-circle' : 'mdi:circle-outline'" />
        </span>
      </button>
      <button
        class="location-choice-info"
        type="button"
        :title="`توضیحات ${locationName(slug)}`"
        :aria-label="`دیدن توضیحات ${locationName(slug)}`"
        @click.stop="emit('info', slug)"
      ><Icon icon="mdi:information-outline" /></button>
    </article>

    <p v-if="!slugs.length" class="location-choice-empty">در حال حاضر هیچ منطقه قابل انتخابی نیست</p>
  </div>
</template>

<style scoped>
.location-choice-grid {
  display:grid;
  grid-template-columns:repeat(auto-fit,minmax(210px,1fr));
  gap:.5rem;
  max-height:226px;
  overflow:auto;
  padding:2px;
  direction:rtl;
  scrollbar-width:thin;
  scrollbar-color:rgba(77,229,208,.28) transparent;
}

.location-choice-card {
  position:relative;
  min-height:76px;
  overflow:hidden;
  border:1px solid rgba(70,128,132,.3);
  border-radius:10px;
  background:rgba(2,12,17,.68);
  color:var(--color-pearl-dim);
  transition:border-color .16s ease,background .16s ease,box-shadow .16s ease,transform .16s ease;
}

.location-choice-card:hover { transform:translateY(-1px); }
.location-choice-card.selected {
  border-color:var(--color-amber);
  background:linear-gradient(145deg,rgba(217,168,78,.08),rgba(2,12,17,.78));
  box-shadow:0 0 0 1px rgba(217,168,78,.08),0 8px 24px rgba(0,0,0,.22);
}

.location-choice-select {
  width:100%;
  min-height:76px;
  display:grid;
  grid-template-columns:70px minmax(0,1fr) 22px;
  align-items:center;
  gap:.55rem;
  padding:.34rem 2.25rem .34rem .4rem;
  border:0;
  background:transparent;
  color:inherit;
  text-align:right;
  font-family:var(--font-fa);
  cursor:pointer;
}
.location-choice-select:disabled { cursor:wait; }
.location-choice-select:focus-visible { outline:2px solid var(--color-teal); outline-offset:-3px; }

.location-choice-visual { width:70px; height:52px; display:block; overflow:hidden; border-radius:7px; background:#07171d; }
.location-choice-visual img { width:100%; height:100%; display:block; object-fit:cover; filter:saturate(.8) brightness(.78); transition:filter .15s ease,transform .15s ease; }
.location-choice-card:hover img,.location-choice-card.selected img { filter:saturate(1) brightness(1); transform:scale(1.025); }
.location-choice-fallback { width:100%; height:100%; display:grid; place-items:center; color:#52777a; }
.location-choice-fallback svg { width:25px; height:25px; }

.location-choice-name {
  min-width:0;
  overflow:visible;
  color:#d5e1de;
  font-size:.7rem;
  line-height:1.55;
  overflow-wrap:normal;
  text-overflow:clip;
  white-space:normal;
  word-break:normal;
}
.location-choice-state { color:#4c6f72; }
.location-choice-state svg { width:18px; height:18px; display:block; }
.location-choice-card.selected .location-choice-state { color:var(--color-amber); }

.location-choice-info {
  position:absolute;
  top:7px;
  right:7px;
  z-index:2;
  width:25px;
  height:25px;
  display:grid;
  place-items:center;
  padding:0;
  border:1px solid rgba(70,128,132,.38);
  border-radius:50%;
  background:rgba(1,9,13,.82);
  color:#779294;
  cursor:pointer;
}
.location-choice-info:hover { border-color:var(--color-teal); color:var(--color-teal); }
.location-choice-info svg { width:15px; height:15px; }
.location-choice-empty { grid-column:1/-1; margin:.35rem auto; color:var(--color-pearl-dim); font-size:.68rem; }

@media (max-width:520px) {
  .location-choice-grid { grid-template-columns:1fr; max-height:210px; }
}

@media (max-height:700px) {
  .location-choice-grid { max-height:150px; }
  .location-choice-card,.location-choice-select { min-height:60px; }
  .location-choice-visual { width:58px; height:42px; }
  .location-choice-select { grid-template-columns:58px minmax(0,1fr) 20px; }
}
</style>
