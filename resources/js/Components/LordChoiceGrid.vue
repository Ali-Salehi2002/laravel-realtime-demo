<script setup>
import { Icon } from '@iconify/vue';

const props = defineProps({
  choices: { type: Array, default: () => [] },
  selectedId: { type: String, default: null },
  lordDefs: { type: Object, required: true },
  busy: { type: Boolean, default: false },
});

const emit = defineEmits(['select', 'info']);

function lordName(slug) {
  return props.lordDefs[slug]?.name_fa || slug;
}
</script>

<template>
  <div class="lord-choice-grid">
    <article
      v-for="choice in choices"
      :key="choice.id"
      class="lord-choice-card"
      :class="{ selected: selectedId === choice.id }"
    >
      <button
        class="lord-choice-select"
        type="button"
        :aria-label="`انتخاب لرد ${lordName(choice.slug)}`"
        :aria-pressed="selectedId === choice.id"
        :disabled="busy"
        @click="emit('select', choice.id)"
      >
        <span class="lord-choice-visual">
          <img
            v-if="lordDefs[choice.slug]?.image_path"
            :src="lordDefs[choice.slug].image_path"
            alt=""
            loading="lazy"
          >
          <span v-else class="lord-choice-fallback"><Icon icon="mdi:crown-outline" /></span>
        </span>
        <strong class="lord-choice-name">{{ lordName(choice.slug) }}</strong>
        <span class="lord-choice-state" aria-hidden="true">
          <Icon :icon="selectedId === choice.id ? 'mdi:check-circle' : 'mdi:circle-outline'" />
        </span>
      </button>

      <button
        class="lord-choice-info"
        type="button"
        :title="`توضیحات ${lordName(choice.slug)}`"
        :aria-label="`دیدن توضیحات ${lordName(choice.slug)}`"
        @click.stop="emit('info', choice.slug)"
      ><Icon icon="mdi:information-outline" /></button>
    </article>

    <p v-if="!choices.length" class="lord-choice-empty">در حال حاضر هیچ لرد قابل انتخابی نیست</p>
  </div>
</template>

<style scoped>
.lord-choice-grid {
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

.lord-choice-card {
  position:relative;
  min-height:76px;
  overflow:hidden;
  border:1px solid rgba(70,128,132,.3);
  border-radius:10px;
  background:rgba(2,12,17,.68);
  color:var(--color-pearl-dim);
  transition:border-color .16s ease,background .16s ease,box-shadow .16s ease,transform .16s ease;
}

.lord-choice-card:hover { transform:translateY(-1px); }
.lord-choice-card.selected {
  border-color:var(--color-amber);
  background:linear-gradient(145deg,rgba(217,168,78,.08),rgba(2,12,17,.78));
  box-shadow:0 0 0 1px rgba(217,168,78,.08),0 8px 24px rgba(0,0,0,.22);
}

.lord-choice-select {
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
.lord-choice-select:disabled { cursor:wait; }
.lord-choice-select:focus-visible { outline:2px solid var(--color-teal); outline-offset:-3px; }

.lord-choice-visual { width:70px; height:52px; display:block; overflow:hidden; border-radius:7px; background:#07171d; }
.lord-choice-visual img { width:100%; height:100%; display:block; object-fit:cover; object-position:center 20%; filter:saturate(.8) brightness(.78); transition:filter .15s ease,transform .15s ease; }
.lord-choice-card:hover img,.lord-choice-card.selected img { filter:saturate(1) brightness(1); transform:scale(1.025); }
.lord-choice-fallback { width:100%; height:100%; display:grid; place-items:center; color:#52777a; }
.lord-choice-fallback svg { width:25px; height:25px; }

.lord-choice-name {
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
.lord-choice-state { color:#4c6f72; }
.lord-choice-state svg { width:18px; height:18px; display:block; }
.lord-choice-card.selected .lord-choice-state { color:var(--color-amber); }

.lord-choice-info {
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
.lord-choice-info:hover { border-color:var(--color-teal); color:var(--color-teal); }
.lord-choice-info svg { width:15px; height:15px; }
.lord-choice-empty { grid-column:1/-1; margin:.35rem auto; color:var(--color-pearl-dim); font-size:.68rem; }

@media (max-width:520px) {
  .lord-choice-grid { grid-template-columns:1fr; max-height:210px; }
}

@media (max-height:700px) {
  .lord-choice-grid { max-height:150px; }
  .lord-choice-card,.lord-choice-select { min-height:60px; }
  .lord-choice-visual { width:58px; height:42px; }
  .lord-choice-select { grid-template-columns:58px minmax(0,1fr) 20px; }
}
</style>
