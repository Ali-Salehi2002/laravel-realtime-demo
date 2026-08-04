<!-- resources/js/Pages/Board.vue -->
<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { Icon } from '@iconify/vue';
import GameCard from '../Components/GameCard.vue';
import LordCard from '../Components/LordCard.vue';
import ThreatGauge from '../Components/ThreatGauge.vue';
import ExplorePanel from '../Components/ExplorePanel.vue';
import PendingInteractionOverlay from '../Components/PendingInteractionOverlay.vue';
import RecruitLordPanel from '../Components/RecruitLordPanel.vue';
import ControlLocationPanel from '../Components/ControlLocationPanel.vue';
import ScoreboardOverlay from '../Components/ScoreboardOverlay.vue';
import ActivatedPowersPanel from '../Components/ActivatedPowersPanel.vue';
import PlayerTableau from '../Components/PlayerTableau.vue';
import LordZoomOverlay from '../Components/LordZoomOverlay.vue';
import SeatAlliesOverlay from '../Components/SeatAlliesOverlay.vue';
import { makeEcho } from '../echo';
import { findMySeat } from '../seatIdentity';
import { sendAction, registerHandUpdater } from '../gameActions';
import LocationZoomOverlay from '../Components/LocationZoomOverlay.vue';
import { sortHand, isGroupStart } from '../cardSort';

const props = defineProps({ roomCode: String, seatNames: Object });

const state = ref(null);
const gameStatus = ref('active');
const hand = ref([]);
const lordDefs = ref({});
const mySeat = ref(findMySeat(props.roomCode));
const actionError = ref('');
const recruitTarget = ref(null);
const buyBusy = ref(false);
const zoomLordSlug = ref(null);
const expandedSeat = ref(null);
const locationDefs = ref({});
const zoomLocationSlug = ref(null);
const sortedHand = computed(() => sortHand(hand.value));
let echo;

const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];
const RACE_ICONS = {
  octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse',
  jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell',
};

const toastMessage = ref(null);
let toastTimer = null;

function showToast(msg) {
  toastMessage.value = msg;
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => { toastMessage.value = null; }, 3500);
}

const hasAlchemist = computed(() => {
  if (!state.value || !mySeat.value) return false;
  return state.value.seats_public.find((s) => s.seat_index === mySeat.value.seatIndex)?.recruited_lords
    .some((rl) => rl.lord_slug === 'alchemist' && rl.status === 'free') ?? false;
});
const selectedSupportRaces = ref([]);

function padSlots(arr, size) {
  const out = [...(arr || [])];
  while (out.length < size) out.push(null);
  return out;
}

function toggleSupportRace(race) {
  if (!hasAlchemist.value) { doRequestSupport(race); return; }
  const i = selectedSupportRaces.value.indexOf(race);
  if (i === -1) { if (selectedSupportRaces.value.length < 2) selectedSupportRaces.value.push(race); }
  else selectedSupportRaces.value.splice(i, 1);
}

function totalKeys(sp) {
  const lordKeys = sp.recruited_lords
    .filter((rl) => rl.status === 'free')
    .reduce((sum, rl) => sum + (lordDefs.value[rl.lord_slug]?.key_count ?? 0), 0);
  return sp.free_keys + lordKeys;
}

registerHandUpdater((newHand) => { hand.value = newHand; });

async function loadLocationDefs() {
  locationDefs.value = await (await fetch('/locations')).json();
}

async function loadState() {
  const res = await fetch(`/rooms/${props.roomCode}/state`);
  const data = await res.json();
  state.value = data.state;
  gameStatus.value = data.status;
}

async function confirmSupport() {
  actionError.value = '';
  try {
    await sendAction(props.roomCode, mySeat.value, 'request_support', {
      race: selectedSupportRaces.value[0], second_race: selectedSupportRaces.value[1] ?? null,
    });
    selectedSupportRaces.value = [];
  } catch (e) { actionError.value = e.message; }
}

async function loadHand() {
  if (!mySeat.value) return;
  const res = await fetch(`/rooms/${props.roomCode}/hand`, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
    body: JSON.stringify({ seat_index: mySeat.value.seatIndex, rejoin_token: mySeat.value.token }),
  });
  hand.value = (await res.json()).hand;
}

async function loadLordDefs() {
  lordDefs.value = await (await fetch('/lords')).json();
}

onMounted(async () => {
  await Promise.all([loadState(), loadHand(), loadLordDefs(), loadLocationDefs()]);

  echo = makeEcho(mySeat.value?.token ?? null);
  echo.channel(`games.${props.roomCode}`).listen('.state.updated', (e) => {
    state.value = e.state;
    gameStatus.value = e.status;

    if (
      e.last_event?.type === 'lord_recruited' &&
      e.last_event.payload.ability_skipped &&
      mySeat.value?.seatIndex === e.last_event.payload.seat_index
    ) {
      showToast('قدرت این لرد در حال حاضر هدفی برای اعمال نداشت.');
    }
  });
  

  if (mySeat.value) {
    echo.private(`games.${props.roomCode}.seat.${mySeat.value.seatIndex}`)
      .listen('.hand.updated', (e) => { hand.value = e.hand; });
  }
});
onUnmounted(() => echo?.disconnect());

const activeSeatIndex = computed(() => state.value?.turn?.active_seat);
const isMyTurn = computed(() => mySeat.value && activeSeatIndex.value === mySeat.value.seatIndex);
const canRecruitNow = computed(() => isMyTurn.value && state.value?.turn?.phase === 'plot_at_court');
const showControlLocation = computed(() => isMyTurn.value && state.value?.turn?.phase === 'must_control_location');

const myPearls = computed(() => {
  if (!state.value || !mySeat.value) return 0;
  return state.value.seats_public.find((s) => s.seat_index === mySeat.value.seatIndex)?.pearls ?? 0;
});

const armedSelfDiscount = computed(() => {
  if (!state.value || !mySeat.value) return 0;
  const armed = state.value.armed_abilities.find((a) => a.fires_on === 'self_recruit_lord' && a.owner_seat === mySeat.value.seatIndex);
  return armed ? armed.params.amount : 0;
});

const canPlot = computed(() =>
  state.value && state.value.board.court.length < 6 && state.value.board.lord_deck_count > 0 && myPearls.value >= 1
);

const availableCouncilRaces = computed(() => {
  if (!state.value) return [];
  return Object.entries(state.value.board.council).filter(([, count]) => count > 0).map(([race]) => race);
});

const courtSlots = computed(() => padSlots(state.value?.board?.court, 6));
const trackSlots = computed(() => padSlots(state.value?.board?.exploration_track, 7));

const zoomCanRecruit = computed(() =>
  canRecruitNow.value && zoomLordSlug.value && state.value?.board?.court?.includes(zoomLordSlug.value)
);
const expandedSeatPublic = computed(() =>
  expandedSeat.value !== null ? state.value.seats_public.find((s) => s.seat_index === expandedSeat.value) : null
);

function seatLabel(seatIndex) { return props.seatNames?.[seatIndex] || `بازیکن ${seatIndex + 1}`; }
function raceIcon(race) { return RACE_ICONS[race]; }

function isOfferedSlot(i) {
  return state.value.pending?.type === 'ally_buy_offer' && state.value.pending.payload.card_index === i;
}
const isMyBuyDecision = computed(() =>
  state.value.pending?.type === 'ally_buy_offer' && mySeat.value && state.value.pending.payload.current_seat === mySeat.value.seatIndex
);

async function buyCard() {
  buyBusy.value = true; actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'explore_buy'); }
  catch (e) { actionError.value = e.message; }
  finally { buyBusy.value = false; }
}
async function passCard() {
  buyBusy.value = true; actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'explore_pass'); }
  catch (e) { actionError.value = e.message; }
  finally { buyBusy.value = false; }
}

function openLordZoom(slug) { if (slug) zoomLordSlug.value = slug; }
function confirmRecruitFromZoom() {
  recruitTarget.value = zoomLordSlug.value;
  zoomLordSlug.value = null;
}

async function doPlot() {
  actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'plot_at_court'); }
  catch (e) { actionError.value = e.message; }
}
async function doRequestSupport(race) {
  actionError.value = '';
  try { await sendAction(props.roomCode, mySeat.value, 'request_support', { race }); }
  catch (e) { actionError.value = e.message; }
}
</script>

<template>

<div v-if="toastMessage" class="toast">{{ toastMessage }}</div>

  <div v-if="state" class="board">
    <header class="topbar">
      <span class="room-tag">{{ roomCode }}</span>
      <span class="turn-indicator" :class="{ mine: isMyTurn }">نوبت: {{ seatLabel(activeSeatIndex) }}</span>
    </header>

    <div class="board-main">
      <section class="zone zone-court">
        <div class="court-header">
          <h2 class="zone-label">دربار</h2>
          <div class="council-inline">
            <span v-for="race in RACES" :key="race" class="council-chip">
              <Icon :icon="raceIcon(race)" width="15" height="15" :style="{ color: `var(--race-${race})` }" />
              {{ state.board.council[race] }}
            </span>
          </div>
        </div>
        <div class="slot-row">
          <div v-for="(slug, i) in courtSlots" :key="'court-' + i"
               class="slot lord-slot" :class="{ filled: slug, selectable: slug }"
               @click="openLordZoom(slug)">
            <LordCard v-if="slug" v-bind="lordDefs[slug] || { name_fa: slug }" />
            <span v-else class="slot-index">{{ i + 1 }}</span>
          </div>
        </div>
      </section>

      <section class="zone zone-track">
        <h2 class="zone-label">مسیر اکتشاف</h2>
        <div class="slot-row">
          <div v-for="(entry, i) in trackSlots" :key="'track-' + i"
               class="slot card-slot" :class="{ filled: entry, offered: isOfferedSlot(i) }">
            <GameCard v-if="entry" :race="entry.card.race ?? null" :value="entry.card.value ?? null" :type="entry.card.type" />
            <span v-else class="slot-index">{{ i + 1 }}</span>

            <div v-if="isOfferedSlot(i)" class="offer-inline">
              <template v-if="isMyBuyDecision">
                <button class="mini-btn amber" :disabled="buyBusy" @click="buyCard">خرید</button>
                <button class="mini-btn outline" :disabled="buyBusy" @click="passCard">رد</button>
              </template>
              <span v-else class="mini-note">{{ seatLabel(state.pending.payload.current_seat) }}...</span>
            </div>
          </div>
        </div>
      </section>

      <aside class="zone zone-sidebar">
        <div class="sidebar-block">
          <h2 class="zone-label">هیولا / تهدید</h2>
          <ThreatGauge :position="state.board.threat_track_position" />
        </div>
        <div class="sidebar-block">
          <h2 class="zone-label">مناطق</h2>
          <div class="loc-list">
            <div v-for="slug in state.board.available_locations" :key="slug" class="loc-entry" @click="zoomLocationSlug = slug">
              {{ locationDefs[slug]?.name_fa || slug }}
            </div>
            <p v-if="!state.board.available_locations.length" class="slot-index">—</p>
          </div>
        </div>
      </aside>
    </div>

    <section v-if="mySeat" class="action-toolbar">
      <template v-if="isMyTurn && state.turn.phase === 'plot_at_court'">
        <button class="btn-outline small" :disabled="!canPlot" @click="doPlot">نشستن در دربار</button>
        <button v-for="race in availableCouncilRaces" :key="race" class="race-btn small"
                :class="{ selected: selectedSupportRaces.includes(race) }"
                @click="toggleSupportRace(race)">
          <Icon :icon="raceIcon(race)" width="13" height="13" /> {{ state.board.council[race] }}
        </button>
        <button v-if="hasAlchemist && selectedSupportRaces.length" class="btn-outline small" @click="confirmSupport">
          تأیید ({{ selectedSupportRaces.length }}/۲)
        </button>
        <ActivatedPowersPanel :state="state" :hand="hand" :mySeat="mySeat" :roomCode="roomCode" />
      </template>
      <ExplorePanel :state="state" :mySeat="mySeat" :roomCode="roomCode" :isMyTurn="isMyTurn" />
      <span v-if="!isMyTurn" class="mini-label">منتظر نوبت خود بمانید</span>
      <p v-if="actionError" class="action-error">{{ actionError }}</p>
    </section>

    <section class="seats-strip">
      <div
        v-for="sp in state.seats_public" :key="'seat-' + sp.seat_index"
        class="seat-block" :class="{ active: sp.seat_index === activeSeatIndex }"
        @click="expandedSeat = sp.seat_index"
      >
        <div class="seat-stats">
          <span class="seat-name">{{ seatLabel(sp.seat_index) }}</span>
          <span class="seat-stat"><Icon icon="mdi:circle-outline" width="13" height="13" /> {{ sp.pearls }}</span>
          <span class="seat-stat"><Icon icon="mdi:key" width="13" height="13" /> {{ totalKeys(sp) }}</span>
        </div>
        <PlayerTableau
          :seatPublic="sp" :lordDefs="lordDefs" :locationDefs="locationDefs"
          @zoom-lord="openLordZoom" @zoom-location="zoomLocationSlug = $event"
        />
      </div>
    </section>

    <section v-if="mySeat" class="hand-dock">
      <span class="hand-label">دست شما</span>
      <div class="hand-fan">
        <div
          v-for="(card, i) in sortedHand" :key="card.id"
          class="fan-slot" :class="{ 'group-start': isGroupStart(sortedHand, i) }"
          :style="{ '--i': i, '--n': sortedHand.length }"
        >
          <GameCard :race="card.race" :value="card.value" type="ally" />
        </div>
        <p v-if="!hand.length" class="empty-hand-note">دست شما خالی است</p>
      </div>
    </section>

    <ControlLocationPanel
      v-if="showControlLocation"
      :state="state" :lordDefs="lordDefs" :locationDefs="locationDefs"
      :mySeat="mySeat" :roomCode="roomCode"
      @zoom-location="zoomLocationSlug = $event"
    />
    <PendingInteractionOverlay v-if="state.pending && state.pending.type !== 'ally_buy_offer'" :pending="state.pending" :state="state" :mySeat="mySeat" :lordDefs="lordDefs" :roomCode="roomCode" :hand="hand" />
    <RecruitLordPanel
      v-if="recruitTarget"
      :lordSlug="recruitTarget"
      :lordDef="lordDefs[recruitTarget]"
      :hand="hand"
      :myPearls="myPearls"
      :armedDiscount="armedSelfDiscount"
      :mySeat="mySeat"
      :roomCode="roomCode"
      :hasMasterOfMagic="state.seats_public.find(s => s.seat_index === mySeat?.seatIndex)?.recruited_lords.some(rl => rl.lord_slug === 'master_of_magic' && rl.status === 'free')"
      @close="recruitTarget = null"
    />
    <LordZoomOverlay
      v-if="zoomLordSlug"
      :lordDef="lordDefs[zoomLordSlug] || { name_fa: zoomLordSlug }"
      :canRecruit="zoomCanRecruit"
      @close="zoomLordSlug = null"
      @recruit="confirmRecruitFromZoom"
    />
    <LocationZoomOverlay
      v-if="zoomLocationSlug"
      :locationDef="locationDefs[zoomLocationSlug] || { name_fa: zoomLocationSlug, description_fa: '' }"
      @close="zoomLocationSlug = null"
    />
    <SeatAlliesOverlay
      v-if="expandedSeatPublic"
      :seatPublic="expandedSeatPublic"
      :seatName="seatLabel(expandedSeat)"
      @close="expandedSeat = null"
    />
    <ScoreboardOverlay v-if="gameStatus === 'finished' && state.final_scores" :finalScores="state.final_scores" :winnerSeat="state.winner_seat" :seatNames="seatNames" />
  </div>
  <div v-else class="loading">در حال بارگذاری...</div>
</template>

<style scoped>
.board { min-height: 100vh; display: flex; flex-direction: column; background: var(--color-abyss); color: var(--color-pearl); }

.topbar { display: flex; align-items: center; gap: 1rem; padding: 0.4rem 1.25rem; border-bottom: 1px solid var(--color-current); font-family: var(--font-mono); font-size: 0.85rem; }
.room-tag { color: var(--color-teal); }
.turn-indicator { color: var(--color-pearl-dim); font-family: var(--font-fa); }
.turn-indicator.mine { color: var(--color-amber); font-weight: 600; }

.board-main {
  flex: 1 1 auto;              /* claims leftover vertical space, not seats-strip */
  display: grid;
  grid-template-columns: 1fr 170px;
  grid-template-areas: "court sidebar" "track sidebar";
  align-content: center;       /* centers the two rows within that reclaimed space */
  gap: 1px;
  background: var(--color-current);
}
.zone { background: var(--color-abyss); padding: 1.25rem 1.75rem; }
.zone-court { grid-area: court; }
.zone-track { grid-area: track; }
.zone-sidebar { grid-area: sidebar; display: flex; flex-direction: column; gap: 1px; background: var(--color-current); }
.sidebar-block { background: var(--color-abyss); padding: 0.6rem 0.8rem; }

.court-header { display: flex; align-items: center; justify-content: space-between; margin-bottom: 0.6rem; }
.council-inline { display: flex; gap: 0.7rem; }
.council-chip { display: flex; align-items: center; gap: 0.25rem; font-family: var(--font-mono); font-size: 0.72rem; color: var(--color-pearl-dim); }

.zone-label { font-family: var(--font-fa); font-size: 0.75rem; color: var(--color-pearl-dim); }

.slot-row { display: flex; gap: 0.75rem; flex-wrap: wrap; }
.slot { position: relative; display: flex; align-items: center; justify-content: center; border: 1.5px dashed var(--color-current); border-radius: 10px; color: var(--color-pearl-dim); }
.lord-slot { width: 108px; height: 150px; }
.card-slot { width: 92px; height: 128px; }
.loc-slot { width: 100%; height: 44px; }
.slot.filled { border-style: solid; border-color: transparent; }
.slot.selectable { cursor: pointer; transition: transform 0.15s ease; }
.slot.selectable:hover { transform: translateY(-3px); }
.slot.offered { overflow: visible; border-color: var(--color-amber) !important; box-shadow: 0 0 10px rgba(255, 155, 74, 0.5); }
.slot-index { font-family: var(--font-mono); font-size: 0.85rem; opacity: 0.4; }
.loc-name { font-family: var(--font-fa); font-size: 0.72rem; color: var(--color-pearl); }
.loc-list { display: flex; flex-direction: column; gap: 0.4rem; }

.offer-inline { position: absolute; top: 100%; left: 50%; transform: translateX(-50%); margin-top: 0.3rem; display: flex; gap: 0.3rem; white-space: nowrap; z-index: 2; }
.mini-btn { font-family: var(--font-fa); font-size: 0.7rem; border-radius: 6px; padding: 0.2rem 0.55rem; cursor: pointer; border: none; }
.mini-btn.amber { background: var(--color-amber); color: var(--color-abyss); font-weight: 600; }
.mini-btn.outline { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); }
.mini-btn:disabled { opacity: 0.4; cursor: not-allowed; }
.mini-note { font-family: var(--font-fa); font-size: 0.68rem; color: var(--color-amber); }

.action-toolbar { display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap; padding: 0.5rem 1.25rem; border-top: 1px solid var(--color-current); border-bottom: 1px solid var(--color-current); font-family: var(--font-fa); }
.mini-label { font-size: 0.78rem; color: var(--color-pearl-dim); }
.action-error { color: var(--color-amber); font-size: 0.75rem; width: 100%; }

.seats-strip {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); /* stretches to fill the row evenly, any player count */
  gap: 1.25rem;
  padding: 1.25rem 1.5rem;
}
.seat-block { border: 1px solid var(--color-current); border-radius: 10px; padding: 0.85rem 1.1rem; cursor: pointer; }
.seat-block:hover { border-color: var(--color-pearl-dim); }
.seat-block.active { border-color: var(--color-teal); box-shadow: 0 0 10px rgba(53, 216, 196, 0.3); }
.seat-stats { display: flex; align-items: center; gap: 0.8rem; margin-bottom: 0.6rem; font-family: var(--font-fa); font-size: 0.85rem; }
.seat-stat { display: flex; align-items: center; gap: 0.25rem; font-family: var(--font-mono); color: var(--color-pearl-dim); }

.hand-dock { border-top: 1px solid var(--color-current); background: var(--color-trench); padding: 0.4rem 1.25rem 0.5rem; display: flex; align-items: center; gap: 1rem; }
.hand-label { font-family: var(--font-fa); font-size: 0.75rem; color: var(--color-pearl-dim); flex-shrink: 0; }
.hand-fan { display: flex; flex-wrap: wrap; align-items: center; min-height: 70px; }
.fan-slot { margin-inline-start: -30px; transform: rotate(calc((var(--i) - (var(--n) - 1) / 2) * 5deg)) scale(0.62); transform-origin: bottom; transition: transform 0.15s ease; }
.fan-slot:first-child { margin-inline-start: 0; }
.fan-slot:hover { transform: rotate(calc((var(--i) - (var(--n) - 1) / 2) * 5deg)) scale(0.75) translateY(-10px); z-index: 5; }
.empty-hand-note { font-family: var(--font-fa); color: var(--color-pearl-dim); font-size: 0.8rem; }

.btn-outline, .race-btn { background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.35rem 0.7rem; font-family: var(--font-fa); cursor: pointer; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 0.25rem; }
.btn-outline:disabled { opacity: 0.3; cursor: not-allowed; }

.loading { padding: 2rem; color: var(--color-pearl-dim); font-family: var(--font-fa); min-height: 100vh; display: flex; align-items: center; justify-content: center; }

@media (max-width: 900px) {
  .board-main { grid-template-columns: 1fr; grid-template-areas: "court" "track" "sidebar"; }
}
.race-btn.selected { border-color: var(--color-amber); color: var(--color-amber); }
.toast {
  position: fixed; top: 1rem; left: 50%; transform: translateX(-50%);
  background: var(--color-trench); border: 1px solid var(--color-amber); color: var(--color-amber);
  border-radius: 8px; padding: 0.6rem 1.2rem; font-family: var(--font-fa); font-size: 0.85rem;
  z-index: 200; box-shadow: 0 0 12px rgba(255, 155, 74, 0.3);
}
.loc-entry { font-family: var(--font-fa); font-size: 0.72rem; color: var(--color-pearl); border: 1px solid var(--color-current); border-radius: 6px; padding: 0.3rem 0.6rem; cursor: pointer; margin-bottom: 0.3rem; }
.loc-entry:hover { border-color: var(--color-teal); }
.fan-slot.group-start { margin-inline-start: 4px; } /* small real gap instead of the usual overlap, marks a new race starting */
</style>