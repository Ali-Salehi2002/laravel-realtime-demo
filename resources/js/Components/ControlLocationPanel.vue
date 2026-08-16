<script setup>
import { computed, ref, watch } from 'vue';
import { Icon } from '@iconify/vue';
import LordCard from './LordCard.vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  lordDefs: { type: Object, required: true },
  locationDefs: { type: Object, required: true },
  mySeat: { type: Object, required: true },
  roomCode: { type: String, required: true },
});

const emit = defineEmits(['zoom-location']);
const error = ref('');
const busy = ref(false);
const selectedLocationSlug = ref(null);
const selectedLordIds = ref([]);
const drawCount = ref(4);

const mySeatPublic = computed(() => props.state.seats_public.find(
  (seat) => seat.seat_index === props.mySeat.seatIndex,
));
const drawUsed = computed(() => props.state.turn.location_draw_used ?? false);
const choiceLocations = computed(() => props.state.turn.location_choice_slugs
  ?? props.state.board.available_locations
  ?? []);
const remainingLocationTiles = computed(() => Math.max(0, props.state.board.location_deck_count ?? 0));
const maxDrawCount = computed(() => Math.min(4, remainingLocationTiles.value));
const drawOptions = computed(() => Array.from({ length: maxDrawCount.value }, (_, index) => index + 1));

watch(maxDrawCount, (maximum) => {
  drawCount.value = maximum > 0 ? Math.min(Math.max(drawCount.value, 1), maximum) : 0;
}, { immediate: true });

const plan = computed(() => {
  const seat = mySeatPublic.value;
  if (!seat) return { freeKeysToSpend: 0, needsChoice: false, remaining: 0, forcedIds: [], eligibleLords: {} };

  const freeKeysToSpend = Math.min(seat.free_keys, 3);
  const remaining = 3 - freeKeysToSpend;
  const freeLords = seat.recruited_lords.filter(
    (lord) => lord.status === 'free' && (props.lordDefs[lord.lord_slug]?.key_count ?? 0) > 0,
  );
  const eligibleLords = Object.fromEntries(freeLords.map((lord) => [
    lord.instance_id,
    props.lordDefs[lord.lord_slug].key_count,
  ]));
  const totalLordKeys = Object.values(eligibleLords).reduce((sum, keys) => sum + keys, 0);

  if (remaining <= 0) return { freeKeysToSpend, needsChoice: false, remaining: 0, forcedIds: [], eligibleLords: {} };
  if (totalLordKeys <= remaining) {
    return { freeKeysToSpend, needsChoice: false, remaining, forcedIds: Object.keys(eligibleLords), eligibleLords: {} };
  }
  return { freeKeysToSpend, needsChoice: true, remaining, forcedIds: [], eligibleLords };
});

const selectedKeySum = computed(() => selectedLordIds.value.reduce(
  (sum, id) => sum + (plan.value.eligibleLords[id] ?? 0),
  0,
));
const canConfirmKeys = computed(() => !plan.value.needsChoice || selectedKeySum.value >= plan.value.remaining);

function selectLocation(slug) {
  selectedLocationSlug.value = slug;
  selectedLordIds.value = [];
  error.value = '';
}

function toggleLord(id) {
  const index = selectedLordIds.value.indexOf(id);
  if (index === -1) selectedLordIds.value.push(id);
  else selectedLordIds.value.splice(index, 1);
}

function lordSlugFor(id) {
  return mySeatPublic.value?.recruited_lords.find((lord) => lord.instance_id === id)?.lord_slug;
}

async function drawTiles() {
  if (maxDrawCount.value === 0) return;
  error.value = '';
  busy.value = true;
  try {
    await sendAction(props.roomCode, props.mySeat, 'control_location_draw', { draw_count: drawCount.value });
    selectedLocationSlug.value = null;
    selectedLordIds.value = [];
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}

async function confirmTake() {
  if (!selectedLocationSlug.value) return;
  error.value = '';
  busy.value = true;
  try {
    const input = { location_slug: selectedLocationSlug.value };
    if (plan.value.needsChoice) input.cover_lord_instance_ids = selectedLordIds.value;
    await sendAction(props.roomCode, props.mySeat, 'control_location', input);
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div class="overlay-backdrop" dir="rtl">
    <div class="overlay-panel">
      <header class="overlay-header">
        <div class="phase-heading">
          <span class="phase-mark" aria-hidden="true"><Icon icon="mdi:map-marker-radius-outline" /></span>
          <div>
            <p class="overlay-kicker"><Icon icon="mdi:alert-decagram-outline" /> مرحله اجباری</p>
            <h2 class="overlay-title">کنترل منطقه</h2>
            <p class="overlay-subtitle">یک منطقه انتخاب کنید و سه کلید برای تصاحب آن بپردازید.</p>
          </div>
        </div>
        <div class="key-summary" aria-label="کلیدهای آزاد شما">
          <span class="key-summary-icon"><Icon icon="mdi:key-variant" /></span>
          <span>کلید آزاد شما</span>
          <strong>{{ mySeatPublic?.free_keys ?? 0 }}</strong>
        </div>
      </header>

      <div class="flow-progress" aria-label="مراحل کنترل منطقه">
        <span class="active"><b>۱</b> انتخاب منطقه</span>
        <i aria-hidden="true" />
        <span :class="{ active: selectedLocationSlug }"><b>۲</b> پرداخت کلیدها</span>
      </div>

      <section class="panel-section locations-section">
        <div class="loc-row">
          <article
            v-for="slug in choiceLocations"
            :key="slug"
            class="loc-pick"
            :class="{ selected: selectedLocationSlug === slug }"
          >
            <button
              class="loc-select"
              type="button"
              :aria-pressed="selectedLocationSlug === slug"
              :disabled="busy"
              @click="selectLocation(slug)"
            >
              <span class="loc-visual">
                <img
                  v-if="locationDefs[slug]?.image_path"
                  class="loc-image"
                  :src="locationDefs[slug].image_path"
                  alt=""
                  loading="lazy"
                >
                <span v-else class="loc-image-fallback"><Icon icon="mdi:island-variant" /></span>
              </span>
              <span class="loc-copy">
                <strong class="loc-name">{{ locationDefs[slug]?.name_fa || slug }}</strong>
              </span>
              <span class="selection-mark" aria-hidden="true">
                <Icon :icon="selectedLocationSlug === slug ? 'mdi:check-circle' : 'mdi:circle-outline'" />
              </span>
            </button>
            <button
              class="info-btn"
              type="button"
              :title="`توضیحات ${locationDefs[slug]?.name_fa || slug}`"
              :aria-label="`دیدن توضیحات ${locationDefs[slug]?.name_fa || slug}`"
              @click.stop="emit('zoom-location', slug)"
            ><Icon icon="mdi:information-outline" /></button>
          </article>
          <p v-if="!choiceLocations.length" class="empty-note">در حال حاضر هیچ منطقه قابل انتخابی نیست</p>
        </div>
      </section>

      <section v-if="!drawUsed" class="draw-block">
        <div class="draw-intro">
          <span class="draw-mark" aria-hidden="true"><Icon icon="mdi:radar" /></span>
          <div>
            <div class="draw-badges">
              <span class="alternative-badge">گزینهٔ جایگزین</span>
              <span class="remaining-badge" :class="{ empty: remainingLocationTiles === 0 }">
                <Icon icon="mdi:layers-triple-outline" />
                <strong>{{ remainingLocationTiles }}</strong> منطقه باقی مانده
              </span>
            </div>
            <p class="section-label">کشف مناطق جدید</p>
            <p v-if="remainingLocationTiles" class="section-help">مناطق آشکار فعلی کنار نمی‌روند، اما پس از کشف فقط می‌توانید یکی از مناطق جدید را انتخاب کنید.</p>
            <p v-else class="section-help draw-empty-copy">همهٔ کاشی‌های منطقه آشکار شده‌اند؛ منطقهٔ جدیدی برای کشف باقی نمانده است.</p>
          </div>
        </div>
        <div class="draw-controls">
          <div v-if="drawOptions.length" class="count-picker" role="group" aria-label="تعداد مناطق جدید">
            <span class="count-label">تعداد مناطق</span>
            <div class="count-options">
              <button
                v-for="n in drawOptions"
                :key="n"
                type="button"
                :class="{ selected: drawCount === n }"
                :aria-pressed="drawCount === n"
                :disabled="busy"
                @click="drawCount = n"
              ><strong>{{ n }}</strong><small>منطقه</small></button>
            </div>
          </div>
          <button class="draw-action" :disabled="busy || maxDrawCount === 0" @click="drawTiles">
            <Icon icon="mdi:compass-outline" />
            <span>{{ maxDrawCount === 0 ? 'دستهٔ مناطق خالی است' : `کشف ${drawCount} منطقه` }}</span>
            <Icon icon="mdi:chevron-left" />
          </button>
        </div>
      </section>

      <section v-if="selectedLocationSlug" class="payment-section">
        <div class="payment-heading">
          <div class="payment-title">
            <span class="step-index">۲</span>
            <div><p class="section-label">پرداخت کلیدهای منطقه</p><p class="section-help">سه کلید برای کنترل این منطقه لازم است.</p></div>
          </div>
          <div class="key-progress"><Icon icon="mdi:key-chain" /><span>کلید آماده</span><strong>{{ Math.min(3, plan.freeKeysToSpend + selectedKeySum) }}/3</strong></div>
        </div>

        <template v-if="!plan.needsChoice && plan.forcedIds.length">
          <p class="notice amber">این لردها به‌صورت اجباری زیر منطقه پوشیده می‌شوند.</p>
          <div class="lord-row">
            <div v-for="id in plan.forcedIds" :key="id" class="lord-card-wrap forced"><LordCard v-bind="lordDefs[lordSlugFor(id)] || {}" /></div>
          </div>
        </template>

        <template v-else-if="!plan.needsChoice">
          <p class="notice teal">این منطقه بدون پوشاندن هیچ لردی کنترل می‌شود.</p>
        </template>

        <template v-else>
          <p class="notice amber">{{ plan.remaining }} کلید دیگر لازم است. لردهایی را که باید پوشیده شوند انتخاب کنید.</p>
          <div class="lord-row selectable-row">
            <button
              v-for="(keyCount, id) in plan.eligibleLords"
              :key="id"
              class="lord-card-wrap pickable"
              :class="{ selected: selectedLordIds.includes(id) }"
              type="button"
              @click="toggleLord(id)"
            >
              <LordCard v-bind="lordDefs[lordSlugFor(id)] || {}" />
              <span class="lord-key-count">{{ keyCount }}</span>
            </button>
          </div>
          <p class="warning-note">لردهای انتخابی قدرت خود را برای همیشه از دست می‌دهند.</p>
        </template>
      </section>

      <footer class="overlay-footer">
        <p v-if="error" class="overlay-error">{{ error }}</p>
        <p v-else-if="!selectedLocationSlug" class="footer-hint"><Icon icon="mdi:cursor-default-click-outline" /> ابتدا یک منطقه را انتخاب کنید</p>
        <button v-if="selectedLocationSlug" class="btn-amber" :disabled="busy || !canConfirmKeys" @click="confirmTake">
          <Icon icon="mdi:flag-checkered" /> تأیید کنترل منطقه
        </button>
      </footer>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop {
  position:fixed;
  inset:0;
  z-index:120;
  display:grid;
  place-items:center;
  padding:clamp(.55rem,1.5vw,1.2rem);
  overflow:hidden;
  background:radial-gradient(circle at 50% 30%,color-mix(in srgb,var(--color-teal) 7%,transparent),transparent 42%),rgba(3,8,13,.88);
  backdrop-filter:blur(6px);
  direction:rtl;
  text-align:right;
  font-family:var(--font-fa);
}

.overlay-panel {
  width:min(94vw,720px);
  max-height:min(94dvh,760px);
  min-width:0;
  display:flex;
  flex-direction:column;
  gap:clamp(.48rem,1.1dvh,.75rem);
  overflow:hidden;
  padding:clamp(.75rem,1.6vw,1.2rem);
  border:1px solid color-mix(in srgb,var(--color-current) 72%,var(--color-teal) 28%);
  border-radius:16px;
  background:linear-gradient(145deg,color-mix(in srgb,var(--color-trench) 96%,var(--color-teal) 4%),color-mix(in srgb,var(--color-abyss) 94%,var(--color-trench)));
  box-shadow:0 26px 70px rgba(0,0,0,.58),0 0 28px color-mix(in srgb,var(--color-teal) 7%,transparent);
  direction:rtl;
}

.overlay-header,.payment-heading,.draw-block,.overlay-footer { display:flex; align-items:center; justify-content:space-between; gap:.8rem; }
.overlay-header { flex:0 0 auto; padding-bottom:.55rem; border-bottom:1px solid rgba(57,104,109,.3); }
.overlay-kicker,.overlay-title,.section-label,.section-help,.notice,.warning-note { margin:0; }
.overlay-kicker { color:var(--color-amber); font-size:.65rem; }
.overlay-title { margin-top:.08rem; color:var(--color-pearl); font-size:clamp(1.05rem,2vw,1.45rem); }
.key-summary,.key-progress { flex:0 0 auto; display:grid; grid-template-columns:auto auto; align-items:center; gap:.18rem .55rem; padding:.42rem .68rem; border:1px solid rgba(75,137,140,.32); border-radius:9px; background:rgba(1,10,14,.52); }
.key-summary span,.key-progress span { color:var(--color-pearl-dim); font-size:.62rem; }
.key-summary strong,.key-progress strong { color:var(--color-amber); font:700 .92rem var(--font-mono); }

.panel-section,.payment-section { min-height:0; }
.locations-section { flex:0 0 auto; }
.section-label { color:#cad8d5; font-size:.73rem; font-weight:600; }
.section-help { margin-top:.12rem; color:var(--color-pearl-dim); font-size:.62rem; line-height:1.5; }
.loc-row { display:grid; grid-template-columns:repeat(auto-fit,minmax(118px,1fr)); gap:.42rem; margin-top:.42rem; direction:rtl; }
.loc-pick { min-height:58px; display:grid; grid-template-columns:58px minmax(0,1fr) auto; align-items:center; gap:.45rem; overflow:hidden; padding:.28rem .38rem; border:1px solid var(--color-current); border-radius:8px; background:rgba(1,9,13,.5); color:var(--color-pearl-dim); cursor:pointer; }
.loc-pick:hover,.loc-pick.selected { border-color:var(--color-teal); color:var(--color-teal); background:color-mix(in srgb,var(--color-teal) 8%,var(--color-abyss)); }
.loc-pick.selected { box-shadow:inset 0 0 13px color-mix(in srgb,var(--color-teal) 7%,transparent); }
.loc-image { width:58px; height:42px; display:block; border-radius:5px; object-fit:cover; filter:saturate(.8) brightness(.78); transition:filter .15s ease,transform .15s ease; }
.loc-pick:hover .loc-image,.loc-pick.selected .loc-image { filter:saturate(1) brightness(1); transform:scale(1.025); }
.loc-name { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; font-size:.69rem; }
.info-btn { width:25px; height:25px; flex:0 0 auto; display:grid; place-items:center; padding:0; border:1px solid var(--color-current); border-radius:50%; background:transparent; color:var(--color-pearl-dim); cursor:pointer; }

.draw-block { flex:0 0 auto; padding:.5rem .65rem; border:1px solid rgba(50,94,100,.26); border-radius:9px; background:rgba(1,9,13,.34); }
.draw-row,.draw-select { display:flex; align-items:center; gap:.45rem; }
.draw-select span { color:var(--color-pearl-dim); font-size:.64rem; }
.draw-select select { height:31px; padding:0 .5rem; border:1px solid var(--color-current); border-radius:6px; background:var(--color-abyss); color:var(--color-pearl); font-family:var(--font-mono); }

.payment-section { flex:1 1 auto; display:flex; flex-direction:column; gap:.42rem; overflow:hidden; padding:.56rem .65rem; border:1px solid rgba(217,168,78,.23); border-radius:10px; background:rgba(217,168,78,.025); }
.payment-heading { flex:0 0 auto; }
.notice { flex:0 0 auto; padding:.36rem .5rem; border-radius:6px; font-size:.65rem; line-height:1.45; }
.notice.amber { border:1px solid rgba(217,168,78,.25); background:rgba(217,168,78,.055); color:var(--color-amber); }
.notice.teal { border:1px solid rgba(53,216,196,.25); background:rgba(53,216,196,.05); color:var(--color-teal); }

.lord-row { min-height:0; flex:1 1 auto; display:grid; grid-template-columns:repeat(auto-fit,minmax(56px,104px)); grid-auto-rows:max-content; align-items:start; justify-content:start; gap:.42rem; overflow:hidden; padding:10px; direction:rtl; }
.lord-card-wrap { min-width:0; min-height:0; position:relative; aspect-ratio:92/128; overflow:visible; padding:2px; border:1px solid rgba(217,168,78,.25); border-radius:8px; background:transparent; }
.lord-card-wrap :deep(.lord-card) { width:100%!important; height:100%!important; max-width:100%; max-height:100%; }
.lord-card-wrap.pickable { color:inherit; cursor:pointer; transition:border-color .15s ease,box-shadow .15s ease; }
.lord-card-wrap.pickable:hover,.lord-card-wrap.pickable.selected { border-color:var(--color-teal); box-shadow:0 0 8px rgba(53,216,196,.24),0 0 20px rgba(53,216,196,.14); }
.lord-key-count { position:absolute; top:5px; left:5px; width:21px; height:21px; display:grid; place-items:center; border-radius:50%; background:var(--color-amber); color:var(--color-abyss); font:700 .66rem var(--font-mono); }
.warning-note { flex:0 0 auto; color:#9b746c; font-size:.6rem; }

.overlay-footer { flex:0 0 auto; min-height:34px; padding-top:.1rem; }
.btn-outline,.btn-amber { min-height:32px; padding:.38rem .85rem; border-radius:7px; font-family:var(--font-fa); font-size:.68rem; font-weight:700; cursor:pointer; }
.btn-outline { border:1px solid var(--color-teal); background:transparent; color:var(--color-teal); }
.btn-amber { border:0; background:var(--color-amber); color:var(--color-abyss); }
.btn-outline:disabled,.btn-amber:disabled { opacity:.35; cursor:not-allowed; }
.overlay-error { margin:0; margin-inline-end:auto; color:var(--color-amber); font-size:.66rem; }
.empty-note { grid-column:1/-1; margin:.35rem auto; color:var(--color-pearl-dim); font-size:.68rem; }

@media (max-height:700px) {
  .overlay-panel { gap:.36rem; padding:.58rem .72rem; }
  .overlay-header { padding-bottom:.38rem; }
  .section-help { display:none; }
  .loc-pick { min-height:48px; grid-template-columns:46px minmax(0,1fr) auto; }
  .loc-image { width:46px; height:34px; }
  .draw-block,.payment-section { padding:.38rem .5rem; }
  .lord-row { grid-template-columns:repeat(auto-fit,minmax(48px,78px)); }
  .warning-note { display:none; }
}

@media (max-width:620px) {
  .overlay-backdrop { align-items:end; padding:0; }
  .overlay-panel { width:100%; max-height:96dvh; border-right:0; border-bottom:0; border-left:0; border-radius:16px 16px 0 0; }
  .loc-row { grid-template-columns:repeat(2,minmax(0,1fr)); }
  .draw-block,.payment-heading { align-items:stretch; flex-direction:column; }
  .draw-row { justify-content:space-between; }
  .key-progress { width:100%; justify-content:space-between; }
  .overlay-footer { align-items:stretch; flex-direction:column; }
  .btn-amber { width:100%; }
  .overlay-error { margin-inline-end:0; text-align:center; }
}

/* Board 2.0 */
.overlay-backdrop { background:rgba(0,7,11,.84); backdrop-filter:blur(12px); }
.overlay-panel { border-color:rgba(77,229,208,.5); background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),radial-gradient(circle at 50% 0%,rgba(77,229,208,.07),transparent 38%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); box-shadow:0 30px 90px rgba(0,0,0,.68),inset 0 1px rgba(255,255,255,.04); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.key-summary,.key-progress,.draw-block,.payment-section { border-color:rgba(70,128,132,.3); background:rgba(1,10,14,.44); }
.loc-pick { border-color:rgba(70,128,132,.32); background:rgba(1,10,14,.52); }
.loc-pick.selected,.lord-card-wrap.selected { border-color:var(--color-amber); box-shadow:0 0 14px rgba(217,168,78,.15); }
.btn-amber { border:1px solid #e6bd63; background:linear-gradient(135deg,#edc96f,#b97b2f); box-shadow:0 8px 20px rgba(185,123,47,.18); }
.btn-outline { background:rgba(77,229,208,.045); }

/* Mandatory location flow */
.overlay-panel {
  position:relative;
  width:min(96vw,820px);
  max-height:min(95dvh,820px);
  gap:.72rem;
  padding:clamp(.85rem,1.8vw,1.35rem);
}

.overlay-header { padding-bottom:.72rem; }
.phase-heading { min-width:0; display:flex; align-items:center; gap:.72rem; }
.phase-mark {
  width:48px;
  height:48px;
  flex:0 0 48px;
  display:grid;
  place-items:center;
  border:1px solid rgba(77,229,208,.34);
  border-radius:13px;
  background:radial-gradient(circle at 35% 28%,rgba(77,229,208,.18),rgba(77,229,208,.035));
  color:var(--color-teal);
  box-shadow:inset 0 1px rgba(255,255,255,.07),0 8px 22px rgba(0,0,0,.3);
}
.phase-mark svg { width:25px; height:25px; }
.overlay-kicker { display:flex; align-items:center; gap:.25rem; font-size:.62rem; font-weight:700; letter-spacing:.02em; }
.overlay-kicker svg { width:14px; height:14px; }
.overlay-subtitle { margin:.14rem 0 0; color:#81999a; font-size:.64rem; line-height:1.55; }

.key-summary {
  min-width:124px;
  grid-template-columns:34px 1fr;
  grid-template-rows:auto auto;
  gap:0 .5rem;
  padding:.52rem .62rem;
  border-color:rgba(217,168,78,.3);
  background:linear-gradient(145deg,rgba(217,168,78,.075),rgba(1,10,14,.55));
}
.key-summary-icon { grid-row:1/3; width:34px; height:34px; display:grid; place-items:center; border-radius:9px; background:rgba(217,168,78,.13); color:var(--color-amber)!important; }
.key-summary-icon svg { width:19px; height:19px; }
.key-summary strong { font-size:1.08rem; line-height:1.1; }

.flow-progress { flex:0 0 auto; display:grid; grid-template-columns:auto minmax(28px,1fr) auto; align-items:center; gap:.5rem; padding:0 .2rem; }
.flow-progress span { display:flex; align-items:center; gap:.35rem; color:#60787b; font-size:.61rem; font-weight:600; transition:color .18s ease; }
.flow-progress span b { width:21px; height:21px; display:grid; place-items:center; border:1px solid rgba(70,128,132,.34); border-radius:50%; background:#061219; color:#688184; font:700 .6rem var(--font-mono); }
.flow-progress span.active { color:var(--color-teal); }
.flow-progress span.active b { border-color:rgba(77,229,208,.58); background:rgba(77,229,208,.12); color:var(--color-teal); box-shadow:0 0 10px rgba(77,229,208,.1); }
.flow-progress i { height:1px; background:linear-gradient(90deg,rgba(70,128,132,.08),rgba(70,128,132,.4),rgba(70,128,132,.08)); }

.locations-section { padding:.65rem; border:1px solid rgba(70,128,132,.24); border-radius:12px; background:rgba(1,10,14,.3); }
.payment-title { display:flex; align-items:center; gap:.58rem; }
.payment-title > div { min-width:0; flex:1 1 auto; }
.step-index { width:27px; height:27px; flex:0 0 27px; display:grid; place-items:center; border:1px solid rgba(77,229,208,.38); border-radius:8px; background:rgba(77,229,208,.08); color:var(--color-teal); font:800 .68rem var(--font-mono); }
.loc-row { grid-template-columns:repeat(auto-fit,minmax(210px,1fr)); gap:.5rem; max-height:226px; overflow:auto; padding:2px; margin-top:0; scrollbar-width:thin; scrollbar-color:rgba(77,229,208,.28) transparent; }
.loc-pick { position:relative; min-height:76px; display:block; padding:0; overflow:hidden; border-color:rgba(70,128,132,.3); border-radius:10px; background:rgba(2,12,17,.68); transition:border-color .16s ease,background .16s ease,box-shadow .16s ease,transform .16s ease; }
.loc-pick:hover { transform:translateY(-1px); }
.loc-pick.selected { border-color:var(--color-amber); background:linear-gradient(145deg,rgba(217,168,78,.08),rgba(2,12,17,.78)); box-shadow:0 0 0 1px rgba(217,168,78,.08),0 8px 24px rgba(0,0,0,.22); }
.loc-select { width:100%; min-height:76px; display:grid; grid-template-columns:70px minmax(0,1fr) 22px; align-items:center; gap:.55rem; padding:.34rem 2.25rem .34rem .4rem; border:0; background:transparent; color:inherit; text-align:right; font-family:var(--font-fa); cursor:pointer; }
.loc-select:disabled { cursor:wait; }
.loc-visual { width:70px; height:52px; display:block; overflow:hidden; border-radius:7px; background:#07171d; }
.loc-image { width:100%; height:100%; border-radius:0; object-fit:cover; }
.loc-image-fallback { width:100%; height:100%; display:grid; place-items:center; color:#52777a; }
.loc-image-fallback svg { width:25px; height:25px; }
.loc-copy { min-width:0; display:flex; flex-direction:column; gap:.12rem; }
.loc-name {
  overflow:visible;
  color:#d5e1de;
  font-size:.7rem;
  line-height:1.55;
  overflow-wrap:normal;
  word-break:normal;
  text-overflow:clip;
  white-space:normal;
}
.selection-mark { color:#4c6f72; }
.selection-mark svg { width:18px; height:18px; display:block; }
.loc-pick.selected .selection-mark { color:var(--color-amber); }
.info-btn { position:absolute; top:7px; right:7px; z-index:2; width:25px; height:25px; border-color:rgba(70,128,132,.38); background:rgba(1,9,13,.82); color:#779294; }
.info-btn:hover { border-color:var(--color-teal); color:var(--color-teal); }
.info-btn svg { width:15px; height:15px; }

.draw-block { grid-template-columns:minmax(0,1fr) auto; align-items:center; gap:1rem; padding:.68rem; border-radius:12px; border-style:dashed; }
.draw-intro { min-width:0; display:flex; align-items:center; gap:.65rem; }
.draw-mark { width:38px; height:38px; flex:0 0 38px; display:grid; place-items:center; border-radius:10px; background:rgba(77,229,208,.08); color:var(--color-teal); }
.draw-mark svg { width:21px; height:21px; }
.draw-badges { display:flex; align-items:center; gap:.28rem; margin-bottom:.2rem; flex-wrap:wrap; }
.alternative-badge { display:inline-flex; padding:.12rem .36rem; border-radius:999px; background:rgba(77,229,208,.08); color:#679294; font-size:.5rem; }
.remaining-badge { display:inline-flex; align-items:center; gap:.2rem; padding:.12rem .38rem; border:1px solid rgba(217,168,78,.22); border-radius:999px; background:rgba(217,168,78,.07); color:#b69b65; font-size:.5rem; }
.remaining-badge svg { width:12px; height:12px; }
.remaining-badge strong { color:var(--color-amber); font:800 .56rem var(--font-mono); }
.remaining-badge.empty { border-color:rgba(141,102,94,.28); background:rgba(141,102,94,.07); color:#96736c; }
.remaining-badge.empty strong { color:#ad8178; }
.draw-empty-copy { color:#a77d74; }
.draw-controls { display:flex; align-items:flex-end; gap:.65rem; }
.count-picker { display:grid; gap:.25rem; }
.count-label { color:#789092; font-size:.55rem; }
.count-options { display:flex; align-items:center; gap:.25rem; padding:.24rem; border:1px solid rgba(70,128,132,.28); border-radius:9px; background:rgba(0,7,11,.48); }
.count-options button { width:42px; height:38px; display:grid; grid-template-rows:auto auto; place-items:center; gap:0; padding:.12rem; border:1px solid transparent; border-radius:7px; background:transparent; color:#71898b; font-family:var(--font-fa); cursor:pointer; transition:.15s ease; }
.count-options button strong { font:800 .72rem var(--font-mono); }
.count-options button small { font-size:.42rem; }
.count-options button:hover,.count-options button.selected { border-color:rgba(217,168,78,.58); background:rgba(217,168,78,.12); color:var(--color-amber); }
.count-options button.selected { box-shadow:inset 0 0 10px rgba(217,168,78,.08); }
.draw-action { min-height:46px; display:flex; align-items:center; gap:.38rem; padding:.45rem .7rem; border:1px solid rgba(77,229,208,.5); border-radius:9px; background:linear-gradient(145deg,rgba(77,229,208,.12),rgba(77,229,208,.035)); color:var(--color-teal); font-family:var(--font-fa); font-size:.62rem; font-weight:700; white-space:nowrap; cursor:pointer; }
.draw-action svg { width:17px; height:17px; }
.draw-action:hover:not(:disabled) { border-color:var(--color-teal); background:rgba(77,229,208,.15); transform:translateY(-1px); }
.draw-action:disabled { opacity:.4; cursor:wait; }

.payment-section { padding:.68rem; border-radius:12px; }
.payment-heading { align-items:center; }
.key-progress { display:flex; grid-template-columns:none; align-items:center; gap:.4rem; }
.key-progress svg { width:17px; height:17px; color:var(--color-amber); }
.key-progress strong { padding-inline-start:.18rem; }

.overlay-footer { justify-content:flex-end; padding-top:.15rem; }
.footer-hint { margin:0 auto 0 0; display:flex; align-items:center; gap:.3rem; color:#607a7d; font-size:.59rem; }
.footer-hint svg { width:15px; height:15px; }
.btn-amber { min-height:38px; display:inline-flex; align-items:center; justify-content:center; gap:.38rem; padding:.46rem 1rem; }
.btn-amber svg { width:17px; height:17px; }

@media (max-width:760px) {
  .overlay-panel { max-height:97dvh; gap:.55rem; padding:.75rem; }
  .overlay-subtitle { display:none; }
  .phase-mark { width:42px; height:42px; flex-basis:42px; }
  .key-summary { min-width:105px; }
  .draw-block { grid-template-columns:1fr; gap:.6rem; }
  .draw-controls { width:100%; justify-content:space-between; }
}

@media (max-width:520px) {
  .overlay-header { align-items:center; }
  .phase-mark { display:none; }
  .key-summary { min-width:96px; }
  .key-summary-icon { display:none; }
  .key-summary { grid-template-columns:1fr; text-align:center; }
  .loc-row { grid-template-columns:1fr; max-height:210px; }
  .draw-intro .section-help { display:block; }
  .draw-mark { display:none; }
  .draw-controls { align-items:stretch; flex-direction:column; }
  .count-picker { width:100%; }
  .count-options { display:grid; grid-template-columns:repeat(4,1fr); }
  .count-options button { width:100%; }
  .draw-action { justify-content:center; }
  .payment-heading { align-items:stretch; }
}

@media (max-height:700px) {
  .flow-progress { display:none; }
  .locations-section { padding:.5rem; }
  .loc-row { max-height:150px; }
  .loc-pick,.loc-select { min-height:60px; }
  .loc-visual { width:58px; height:42px; }
  .loc-select { grid-template-columns:58px minmax(0,1fr) 20px; }
  .draw-block { padding:.5rem; }
  .alternative-badge,.draw-intro .section-help { display:none; }
}
</style>
