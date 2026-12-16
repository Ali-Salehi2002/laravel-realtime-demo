<script setup>
import { nextTick, onMounted, onUnmounted, ref, useId } from 'vue';
import { Icon } from '@iconify/vue';
import paletteIcon from '@iconify-icons/game-icons/palette';
import { BOARD_THEMES } from '../boardTheme';

const props = defineProps({ theme: { type: String, required: true } });
const emit = defineEmits(['select']);
const pickerId = useId();
const picker = ref(null);
const trigger = ref(null);
const options = ref(null);
const open = ref(false);

async function togglePicker() {
  open.value = !open.value;
  if (!open.value) return;

  await nextTick();
  options.value?.querySelector('[aria-pressed="true"]')?.focus();
}

function closePicker() {
  open.value = false;
  trigger.value?.focus();
}

function selectTheme(id) {
  emit('select', id);
  closePicker();
}

function dismissFromOutside(event) {
  if (open.value && !picker.value?.contains(event.target)) open.value = false;
}

function dismissOnEscape(event) {
  if (!open.value) return;
  event.stopPropagation();
  closePicker();
}

function dismissOnFocusOut(event) {
  if (open.value && !picker.value?.contains(event.relatedTarget)) open.value = false;
}

onMounted(() => document.addEventListener('pointerdown', dismissFromOutside));
onUnmounted(() => document.removeEventListener('pointerdown', dismissFromOutside));
</script>

<template>
  <div ref="picker" class="board-theme-picker" @keydown.esc="dismissOnEscape" @focusout="dismissOnFocusOut">
    <button
      ref="trigger"
      type="button"
      class="theme-trigger"
      :aria-expanded="open"
      :aria-controls="pickerId"
      aria-label="ظاهر بازی"
      title="ظاهر بازی"
      @click="togglePicker"
    >
      <Icon :icon="paletteIcon" aria-hidden="true" />
      <span>ظاهر بازی</span>
    </button>

    <div v-show="open" :id="pickerId" ref="options" class="theme-options" role="group" aria-label="انتخاب ظاهر بازی">
      <button
        v-for="option in BOARD_THEMES"
        :key="option.id"
        type="button"
        class="theme-option"
        :aria-pressed="option.id === props.theme"
        @click="selectTheme(option.id)"
      >
        <span class="theme-swatch" :class="option.id" aria-hidden="true" />
        <span>{{ option.label }}</span>
        <span v-if="option.id === props.theme" class="theme-check" aria-hidden="true">✓</span>
      </button>
    </div>
  </div>
</template>

<style scoped>
.board-theme-picker { position:relative; flex:0 0 auto; direction:rtl; }
.theme-trigger {
  display:flex; align-items:center; justify-content:center; gap:5px;
  min-width:30px; min-height:29px; padding:4px 8px;
  border:1px solid var(--board-line, #355257); border-radius:7px;
  background:var(--board-inset, transparent); color:var(--board-muted, #a6bec0);
  font-size:10px; white-space:nowrap; cursor:pointer;
}
.theme-trigger:hover, .theme-trigger[aria-expanded='true'] { color:var(--board-accent, #4de5d0); }
.theme-trigger svg { width:15px; height:15px; }
.theme-trigger:focus-visible, .theme-option:focus-visible { outline:2px solid var(--board-accent, #4de5d0); outline-offset:2px; }
.theme-options {
  position:absolute; z-index:1; top:calc(100% + 8px); left:0;
  width:min(205px, calc(100vw - 106px)); padding:5px;
  border:1px solid var(--board-line, #355257); border-radius:9px;
  background:var(--board-dialog, #0b1c23); box-shadow:0 10px 26px rgb(0 0 0 / .33);
}
.theme-option {
  display:grid; width:100%; grid-template-columns:28px minmax(0, 1fr) 15px;
  align-items:center; gap:8px; min-height:36px; padding:4px 6px;
  border:1px solid transparent; border-radius:5px;
  color:var(--board-ink, #eef7f5); text-align:start; font-size:11px; cursor:pointer;
}
.theme-option:hover, .theme-option[aria-pressed='true'] { border-color:var(--board-line, #355257); background:var(--board-inset, #132e35); }
.theme-check { color:var(--board-accent, #4de5d0); font-weight:700; }
.theme-swatch { width:28px; height:19px; border:1px solid; border-radius:3px; }
.theme-swatch.abyss { border-color:#4b938d; background:linear-gradient(145deg, #245e63, #06131c); }
.theme-swatch.captain { border-color:#d7aa78; background:url('../../images/board-captain.webp') center / cover; }
.theme-swatch.navigator { border-color:#c1ad87; background:url('../../images/board-navigator.webp') 62% center / cover; }

@media (max-width:620px) {
  .theme-trigger { padding-inline:4px; }
  .theme-trigger span { display:none; }
}
</style>
