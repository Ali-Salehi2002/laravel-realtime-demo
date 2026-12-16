<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue';

const props = defineProps({
  open: Boolean,
  boardTheme: String,
  events: { type: Array, default: () => [] },
  seatNames: { type: Object, default: () => ({}) },
  lordDefs: { type: Object, default: () => ({}) },
  locationDefs: { type: Object, default: () => ({}) },
  loading: Boolean,
  error: { type: String, default: '' },
});

const emit = defineEmits(['close', 'retry']);
const eventList = ref(null);
const displayEvents = computed(() => [...props.events].reverse());

const raceLabels = {
  octopus: 'اختاپوس',
  crab: 'خرچنگ',
  seahorse: 'اسب دریایی',
  jellyfish: 'عروس دریایی',
  nautilus: 'صدف‌پوش',
};

function seatLabel(seatIndex) {
  if (seatIndex === null || seatIndex === undefined) return 'بازی';
  return props.seatNames?.[seatIndex] || `بازیکن ${Number(seatIndex) + 1}`;
}

function lordLabel(slug) {
  return props.lordDefs?.[slug]?.name_fa || slug || 'یک لرد';
}

function locationLabel(slug) {
  return props.locationDefs?.[slug]?.name_fa || slug || 'یک منطقه';
}

function raceLabel(race) {
  return raceLabels[race] || race || 'ناشناخته';
}

function cardLabel(card) {
  if (!card) return 'یک کارت';
  if (card.type === 'monster') return 'یک هیولا';
  const value = card.value === null || card.value === undefined ? '' : ` با قدرت ${card.value}`;
  return `هم‌پیمان ${raceLabel(card.race)}${value}`;
}

function eventText(event) {
  const player = seatLabel(event.actor_seat);
  const details = event.details || {};

  switch (event.type) {
    case 'game_started': return 'بازی آغاز شد.';
    case 'plot_at_court': return `${player} لرد «${lordLabel(details.lord_revealed)}» را در دربار رو کرد.`;
    case 'explore_started': return `${player} اکتشاف را آغاز کرد و ${cardLabel(details.card)} را رو کرد.`;
    case 'explore_continued': return `${player} به اکتشاف ادامه داد.`;
    case 'ally_bought': return `${player} ${cardLabel(details.card)} را با ${details.price ?? 0} مروارید خرید.`;
    case 'ally_passed': return `${player} از خرید هم‌پیمان گذشت.`;
    case 'ally_taken': return `${player} ${cardLabel(details.card)} را رایگان برداشت${details.bonus_pearl ? ' و یک مروارید جایزه گرفت' : ''}.`;
    case 'monster_fought': return `${player} با هیولا جنگید${details.bonus_pearl ? ' و یک مروارید جایزه گرفت' : ''}.`;
    case 'monster_reward_chosen': return `${player} پاداش هیولا را انتخاب کرد: ${details.pearls ?? 0} مروارید و ${details.tokens ?? 0} نشان.`;
    case 'lord_recruited': return `${player} لرد «${lordLabel(details.lord_slug)}» را به خدمت گرفت.`;
    case 'location_controlled': return `${player} کنترل منطقهٔ «${locationLabel(details.location_slug)}» را به دست گرفت.`;
    case 'locations_drawn': return `${player} ${details.count ?? 0} منطقه از دسته برداشت.`;
    case 'support_requested': return `${player} از شورا ${details.count ?? 0} هم‌پیمان درخواست کرد.`;
    case 'opportunist_used': return `${player} با قدرت فرصت‌طلب، لرد «${lordLabel(details.removed)}» را با «${lordLabel(details.added)}» جایگزین کرد.`;
    case 'oracle_used': return `${player} با قدرت پیشگو ${details.count ?? 0} هم‌پیمان ${raceLabel(details.race)} را کنار گذاشت.`;
    case 'slaver_used': return `${player} از قدرت برده‌دار استفاده کرد.`;
    case 'pearl_donated': return `${player} یک مروارید به ${seatLabel(details.target_seat)} شیتیل داد.`;
    case 'ability_target_resolved': return `${player} قدرت ویژهٔ یک لرد را اجرا کرد.`;
    case 'hand_discarded':
    case 'seat_discarded': return `${player} ${details.count ?? 0} کارت از دست خود کنار گذاشت.`;
    case 'location_swap_resolved': return `${player} جابه‌جایی منطقه را انجام داد.`;
    case 'undo_proposed': return `${player} درخواست بازگشت یک حرکت را ثبت کرد.`;
    case 'undo_vote_cast': return `${player} رأی خود را برای بازگشت ثبت کرد.`;
    case 'undo_rejected': return `${player} درخواست بازگشت را رد کرد.`;
    case 'undo_performed': return 'آخرین حرکت با رأی بازیکنان بازگردانده شد.';
    default: return `${player} یک اقدام انجام داد.`;
  }
}

function eventKind(type) {
  if (type.startsWith('undo_')) return 'undo';
  if (type.includes('lord') || ['plot_at_court', 'opportunist_used'].includes(type)) return 'lord';
  if (type.includes('location')) return 'location';
  if (type.includes('explore') || type.includes('ally') || type.includes('monster')) return 'explore';
  if (type.includes('ability') || type.endsWith('_used')) return 'ability';
  return 'general';
}

function eventMark(type) {
  return {
    undo: '↶', lord: '♛', location: '◇', explore: '⌁', ability: '✦', general: '•',
  }[eventKind(type)];
}

async function scrollToNewest() {
  await nextTick();
  if (eventList.value) eventList.value.scrollTop = 0;
}

function handleEscape(event) {
  if (event.key === 'Escape' && props.open) emit('close');
}

watch(() => [props.open, props.events.length], ([open]) => {
  if (open) void scrollToNewest();
});

onMounted(() => window.addEventListener('keydown', handleEscape));
onUnmounted(() => window.removeEventListener('keydown', handleEscape));
</script>

<template>
  <Teleport to="body">
    <Transition name="history-layer">
      <div v-if="open" class="history-layer" :data-board-theme="boardTheme" dir="rtl">
        <button class="history-backdrop" type="button" aria-label="بستن تاریخچه" @click="emit('close')" />
        <aside class="history-drawer" aria-label="تاریخچه اقدامات" aria-live="polite">
          <header>
            <div>
              <span class="history-heading-mark">⌁</span>
              <span><b>تاریخچه اقدامات</b><small>{{ events.length }} رویداد اخیر</small></span>
            </div>
            <button type="button" aria-label="بستن" @click="emit('close')">×</button>
          </header>

          <div ref="eventList" class="history-list" role="log" aria-relevant="additions">
            <p v-if="loading && !events.length" class="history-state">در حال دریافت رویدادها…</p>
            <p v-else-if="!events.length && !error" class="history-state">هنوز اقدامی ثبت نشده است.</p>

            <article v-for="event in displayEvents" :key="`${event.seq}-${event.type}`" :class="eventKind(event.type)">
              <span class="event-mark" aria-hidden="true">{{ eventMark(event.type) }}</span>
              <div>
                <p>{{ eventText(event) }}</p>
                <small v-if="event.seq !== null && event.seq !== undefined">رویداد {{ event.seq }}</small>
              </div>
            </article>
          </div>

          <div v-if="error" class="history-error" role="alert">
            <span>{{ error }}</span>
            <button type="button" :disabled="loading" @click="emit('retry')">تلاش دوباره</button>
          </div>
        </aside>
      </div>
    </Transition>
  </Teleport>
</template>

<style scoped>
.history-layer { position:fixed; z-index:120; inset:48px 0 0; }
.history-backdrop { position:absolute; inset:0; width:100%; border:0; background:rgba(0,5,8,.52); cursor:default; backdrop-filter:blur(2px); }
.history-drawer { width:min(380px,calc(100vw - 24px)); height:100%; position:absolute; top:0; left:0; display:flex; flex-direction:column; overflow:hidden; border-right:1px solid rgba(77,229,208,.26); background:linear-gradient(155deg,rgba(8,31,40,.99),rgba(1,10,15,.99)); box-shadow:18px 0 45px rgba(0,0,0,.46); color:#d9e5e2; font-family:var(--font-fa,Tahoma,sans-serif); }
.history-drawer > header { min-height:62px; display:flex; align-items:center; justify-content:space-between; gap:12px; padding:10px 14px; border-bottom:1px solid rgba(77,229,208,.15); background:rgba(1,9,13,.3); }
.history-drawer > header > div { display:flex; align-items:center; gap:10px; }
.history-drawer > header span:last-child { display:flex; flex-direction:column; gap:2px; }
.history-drawer > header b { font-size:13px; }
.history-drawer > header small { color:#66868a; font-size:9px; }
.history-drawer > header > button { width:31px; height:31px; border:1px solid rgba(91,139,143,.3); border-radius:7px; background:transparent; color:#809b9e; font-size:20px; cursor:pointer; }
.history-heading-mark { width:32px; height:32px; display:grid; place-items:center; border:1px solid rgba(77,229,208,.3); border-radius:50%; color:#4de5d0; background:rgba(77,229,208,.05); }
.history-list { flex:1; min-height:0; overflow-y:auto; display:flex; flex-direction:column; gap:8px; padding:13px; scrollbar-width:thin; scrollbar-color:rgba(77,229,208,.3) transparent; }
.history-state { margin:auto; color:#617d81; font-size:11px; }
.history-list article { --event-color:#789397; display:grid; grid-template-columns:29px minmax(0,1fr); gap:9px; padding:9px; border:1px solid rgba(82,127,131,.18); border-radius:8px; background:rgba(7,25,32,.6); }
.history-list article.lord { --event-color:#e0b85e; }
.history-list article.location { --event-color:#74c8b9; }
.history-list article.explore { --event-color:#77a3d9; }
.history-list article.ability { --event-color:#b68ad3; }
.history-list article.undo { --event-color:#d4887e; }
.event-mark { width:29px; height:29px; display:grid; place-items:center; border:1px solid color-mix(in srgb,var(--event-color) 48%,transparent); border-radius:50%; color:var(--event-color); background:color-mix(in srgb,var(--event-color) 7%,transparent); font:14px Georgia,serif; }
.history-list article p { margin:0; color:#c8d6d3; font-size:11px; line-height:1.75; }
.history-list article small { display:block; margin-top:3px; color:#4f6d72; font:9px var(--font-mono,monospace); }
.history-error { display:flex; align-items:center; justify-content:space-between; gap:8px; padding:9px 12px; border-top:1px solid rgba(203,105,97,.22); background:rgba(203,105,97,.06); color:#d58a82; font-size:9px; }
.history-error button { min-height:26px; padding:5px 8px; border:1px solid currentColor; border-radius:5px; background:transparent; color:inherit; font-family:inherit; font-size:9px; cursor:pointer; }
.history-layer-enter-active,.history-layer-leave-active { transition:opacity .18s ease; }
.history-layer-enter-active .history-drawer,.history-layer-leave-active .history-drawer { transition:transform .2s ease; }
.history-layer-enter-from,.history-layer-leave-to { opacity:0; }
.history-layer-enter-from .history-drawer,.history-layer-leave-to .history-drawer { transform:translateX(-100%); }
@media (max-width:1050px) { .history-layer { inset:44px 0 0; } }
@media (max-width:620px) { .history-drawer { width:calc(100vw - 18px); } }
@media (max-height:520px) {
  .history-drawer > header { min-height:46px; padding:6px 10px; }
  .history-heading-mark { width:28px; height:28px; }
  .history-list { gap:6px; padding:8px; }
  .history-list article { gap:7px; padding:7px; }
}
@media (prefers-reduced-motion:reduce) { .history-layer,.history-drawer { transition:none !important; } }
</style>
