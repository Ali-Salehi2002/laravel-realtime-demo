<script setup>
import { computed, ref } from 'vue';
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
const locationChoiceMode = computed(() => props.state.turn.location_choice_mode ?? 'revealed');
const choiceLocations = computed(() => props.state.turn.location_choice_slugs
  ?? props.state.board.available_locations
  ?? []);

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
        <div><p class="overlay-kicker">مرحله اجباری</p><h2 class="overlay-title">کنترل منطقه</h2></div>
        <div class="key-summary"><span>کلید آزاد</span><strong>{{ mySeatPublic?.free_keys ?? 0 }}</strong></div>
      </header>

      <section class="panel-section locations-section">
        <p class="section-label">
          {{ locationChoiceMode === 'drawn' ? 'فقط یکی از مناطق تازه آشکارشده را انتخاب کنید' : 'یکی از مناطق آشکار روی میز را انتخاب کنید' }}
        </p>
        <div class="loc-row">
          <div
            v-for="slug in choiceLocations"
            :key="slug"
            class="loc-pick"
            :class="{ selected: selectedLocationSlug === slug }"
            role="button"
            tabindex="0"
            @click="selectLocation(slug)"
            @keyup.enter="selectLocation(slug)"
          >
            <img
              v-if="locationDefs[slug]?.image_path"
              class="loc-image"
              :src="locationDefs[slug].image_path"
              alt=""
              loading="lazy"
            >
            <span class="loc-name">{{ locationDefs[slug]?.name_fa || slug }}</span>
            <button
              class="info-btn"
              type="button"
              :title="`توضیحات ${locationDefs[slug]?.name_fa || slug}`"
              :aria-label="`دیدن توضیحات ${locationDefs[slug]?.name_fa || slug}`"
              @click.stop="emit('zoom-location', slug)"
            >؟</button>
          </div>
          <p v-if="!choiceLocations.length" class="empty-note">در حال حاضر هیچ منطقه قابل انتخابی نیست</p>
        </div>
      </section>

      <section v-if="!drawUsed" class="draw-block">
        <div><p class="section-label">کشف مناطق جدید</p><p class="section-help">این انتخاب جایگزین مناطق آشکار فعلی است؛ پس از کشف، فقط از میان 1 تا 4 منطقه جدید انتخاب می‌کنید.</p></div>
        <div class="draw-row">
          <label class="draw-select"><span>تعداد</span><select v-model.number="drawCount"><option v-for="n in [1, 2, 3, 4]" :key="n" :value="n">{{ n }}</option></select></label>
          <button class="btn-outline" :disabled="busy" @click="drawTiles">کشف کن</button>
        </div>
      </section>

      <section v-if="selectedLocationSlug" class="payment-section">
        <div class="payment-heading">
          <div><p class="section-label">پرداخت کلیدهای منطقه</p><p class="section-help">سه کلید برای کنترل این منطقه لازم است.</p></div>
          <div class="key-progress"><span>کلید انتخاب‌شده</span><strong>{{ Math.min(3, plan.freeKeysToSpend + selectedKeySum) }}/3</strong></div>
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
        <button v-if="selectedLocationSlug" class="btn-amber" :disabled="busy || !canConfirmKeys" @click="confirmTake">تأیید کنترل منطقه</button>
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
</style>
