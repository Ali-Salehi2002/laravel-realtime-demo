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
import UndoVoteOverlay from '../Components/UndoVoteOverlay.vue';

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

async function proposeUndo() {
  try { await sendAction(props.roomCode, mySeat.value, 'propose_undo'); }
  catch (e) { showToast(e.message); } // reuses the toast mechanism already built for ability-skipped notices
}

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
      <button v-if="mySeat && !state.undo_request" class="undo-btn" @click="proposeUndo">↺ بازگشت</button>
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
        <h2 class="zone-label">
          مسیر اکتشاف
          <span class="deck-count">پشته: {{ state.board.exploration_deck_count }} — دورریز: {{ state.board.exploration_discard_count }}</span>
        </h2>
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
    <UndoVoteOverlay v-if="state.undo_request" :undoRequest="state.undo_request" :mySeat="mySeat" :seatLabel="seatLabel" :roomCode="roomCode" />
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
/* =========================================================
   BOARD SHELL
   ========================================================= */

.board {
  --topbar-height: 44px;
  --toolbar-height: 68px;
  --players-height: clamp(112px, 15vh, 145px);
  --hand-height: clamp(145px, 19vh, 180px);
  --sidebar-width: clamp(175px, 15vw, 220px);
  --panel-radius: 14px;
  --panel-border: color-mix(
    in srgb,
    var(--color-current) 80%,
    var(--color-teal) 20%
  );

  width: 100%;
  height: 100vh;
  height: 100dvh;
  min-width: 0;
  overflow: hidden;

  display: grid;
  grid-template-rows:
    var(--topbar-height)
    minmax(0, 1fr)
    var(--players-height)
    var(--toolbar-height)
    var(--hand-height);

  background:
    radial-gradient(
      circle at 50% -20%,
      color-mix(in srgb, var(--color-teal) 10%, transparent),
      transparent 45%
    ),
    var(--color-abyss);

  color: var(--color-pearl);
}

/* Prevent nested flex/grid children from forcing overflow */
.board *,
.board *::before,
.board *::after {
  box-sizing: border-box;
  min-width: 0;
}

/* =========================================================
   TOP BAR
   ========================================================= */

.topbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;

  padding: 0 1rem;
  min-height: 0;

  border-bottom: 1px solid var(--panel-border);
  background: color-mix(
    in srgb,
    var(--color-trench) 88%,
    transparent
  );

  box-shadow: 0 5px 20px rgba(0, 0, 0, 0.12);
  font-family: var(--font-mono);
  font-size: 0.8rem;
  z-index: 10;
}

.room-tag {
  color: var(--color-teal);
  letter-spacing: 0.08em;
  font-weight: 700;
}

.room-tag::before {
  content: "#";
  opacity: 0.5;
  margin-inline-end: 0.15rem;
}

.turn-indicator {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;

  color: var(--color-pearl-dim);
  font-family: var(--font-fa);

  padding: 0.25rem 0.65rem;
  border: 1px solid var(--panel-border);
  border-radius: 999px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 70%,
    transparent
  );
}

.turn-indicator::before {
  content: "";
  width: 7px;
  height: 7px;
  flex: 0 0 auto;

  border-radius: 50%;
  background: var(--color-pearl-dim);
  box-shadow: 0 0 7px currentColor;
}

.turn-indicator.mine {
  color: var(--color-amber);
  border-color: color-mix(
    in srgb,
    var(--color-amber) 55%,
    transparent
  );
  font-weight: 700;
}

.turn-indicator.mine::before {
  background: var(--color-amber);
}

/* =========================================================
   MAIN BOARD
   ========================================================= */

.board-main {
  min-height: 0;
  min-width: 0;
  overflow: hidden;

  display: grid;
  grid-template-columns: minmax(0, 1fr) var(--sidebar-width);
  grid-template-rows:
    minmax(0, 1.02fr)
    minmax(0, 0.68fr);
  grid-template-areas:
    "court sidebar"
    "track sidebar";

  gap: 0.6rem;
  padding: 0.6rem;

  background: transparent;
}

.zone {
  min-height: 0;
  overflow: hidden;

  padding: clamp(0.55rem, 1vw, 0.9rem);

  border: 1px solid var(--panel-border);
  border-radius: var(--panel-radius);

  background:
    linear-gradient(
      145deg,
      color-mix(in srgb, var(--color-trench) 55%, transparent),
      color-mix(in srgb, var(--color-abyss) 94%, transparent)
    );

  box-shadow:
    inset 0 1px 0 rgba(255, 255, 255, 0.025),
    0 7px 20px rgba(0, 0, 0, 0.12);
}

.zone-court {
  grid-area: court;

  display: grid;
  grid-template-rows: auto minmax(0, 1fr);
}

.zone-track {
  grid-area: track;

  display: grid;
  grid-template-rows: auto minmax(0, 1fr);
}

.zone-sidebar {
  grid-area: sidebar;

  display: grid;
  grid-template-rows: minmax(130px, 0.85fr) minmax(0, 1.15fr);
  gap: 0.6rem;

  padding: 0.6rem;
  background: transparent;
}

.sidebar-block {
  min-height: 0;
  overflow: hidden;

  display: flex;
  flex-direction: column;

  padding: 0.65rem;

  border: 1px solid var(--panel-border);
  border-radius: 11px;

  background: color-mix(
    in srgb,
    var(--color-trench) 62%,
    var(--color-abyss)
  );
}

/* =========================================================
   HEADINGS AND COUNCIL
   ========================================================= */

.court-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;

  margin-bottom: 0.55rem;
}

.zone-label {
  margin: 0 0 0.45rem;

  color: var(--color-pearl-dim);
  font-family: var(--font-fa);
  font-size: clamp(0.68rem, 0.75vw, 0.8rem);
  font-weight: 600;

  letter-spacing: 0.02em;
  white-space: nowrap;
}

.court-header .zone-label {
  margin-bottom: 0;
}

.council-inline {
  display: flex;
  align-items: center;
  justify-content: flex-end;
  gap: clamp(0.3rem, 0.75vw, 0.7rem);

  min-width: 0;
}

.council-chip {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.2rem;

  min-width: 36px;
  padding: 0.22rem 0.35rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 80%,
    transparent
  );
  border-radius: 7px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 75%,
    transparent
  );

  color: var(--color-pearl-dim);
  font-family: var(--font-mono);
  font-size: clamp(0.62rem, 0.65vw, 0.72rem);
}

/* =========================================================
   COURT AND EXPLORATION SLOTS
   ========================================================= */

.slot-row {
  min-height: 0;
  min-width: 0;
  overflow: visible;

  display: grid;
  align-items: center;
  justify-content: center;
}

.zone-court .slot-row {
  grid-template-columns: repeat(6, minmax(70px, 108px));
  gap: clamp(0.35rem, 0.8vw, 0.75rem);
}

.zone-track .slot-row {
  grid-template-columns: repeat(7, minmax(60px, 92px));
  gap: clamp(0.3rem, 0.7vw, 0.65rem);
}

.slot {
  position: relative;

  width: 100%;
  min-width: 0;
  min-height: 0;

  display: flex;
  align-items: center;
  justify-content: center;

  overflow: hidden;

  border: 1px dashed color-mix(
    in srgb,
    var(--color-pearl-dim) 38%,
    transparent
  );
  border-radius: 10px;

  background:
    linear-gradient(
      145deg,
      rgba(255, 255, 255, 0.018),
      transparent
    );

  color: var(--color-pearl-dim);
}

.lord-slot {
  width: 100%;
  max-height: 100%;
  aspect-ratio: 108 / 150;
}

.card-slot {
  width: 100%;
  max-height: 100%;
  aspect-ratio: 92 / 128;
}

/*
  Makes card components respect the responsive slot dimensions,
  even if their root elements have their own width and height.
*/
.slot :deep(> *) {
  max-width: 100%;
  max-height: 100%;
}

.slot :deep(.lord-card),
.slot :deep(.game-card) {
  width: 100% !important;
  height: 100% !important;
}

.slot.filled {
  border-style: solid;
  border-color: transparent;
  background: transparent;
}

.slot.selectable {
  cursor: pointer;

  transition:
    transform 150ms ease,
    filter 150ms ease,
    box-shadow 150ms ease;
}

.slot.selectable:hover {
  z-index: 4;
  transform: translateY(-4px) scale(1.025);
  filter: brightness(1.08);

  box-shadow:
    0 10px 22px rgba(0, 0, 0, 0.28),
    0 0 0 1px color-mix(
      in srgb,
      var(--color-teal) 45%,
      transparent
    );
}

.slot.offered {
  overflow: visible;

  border-color: var(--color-amber) !important;

  box-shadow:
    0 0 0 2px color-mix(
      in srgb,
      var(--color-amber) 25%,
      transparent
    ),
    0 0 18px color-mix(
      in srgb,
      var(--color-amber) 42%,
      transparent
    );
}

.slot-index {
  font-family: var(--font-mono);
  font-size: 0.78rem;
  opacity: 0.3;
}

/* =========================================================
   OFFER CONTROLS
   ========================================================= */

.offer-inline {
  position: absolute;
  inset-inline-start: 50%;
  top: auto;
  bottom: 5px;

  z-index: 6;

  display: flex;
  justify-content: center;
  gap: 0.25rem;

  transform: translateX(-50%);
  white-space: nowrap;
}

.mini-btn {
  padding: 0.2rem 0.5rem;

  border: 1px solid transparent;
  border-radius: 6px;

  font-family: var(--font-fa);
  font-size: 0.66rem;
  cursor: pointer;
}

.mini-btn.amber {
  background: var(--color-amber);
  color: var(--color-abyss);
  font-weight: 700;
}

.mini-btn.outline {
  border-color: var(--color-teal);
  background: color-mix(
    in srgb,
    var(--color-abyss) 80%,
    transparent
  );
  color: var(--color-teal);
}

.mini-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.mini-note {
  padding: 0.2rem 0.4rem;

  border-radius: 5px;
  background: rgba(0, 0, 0, 0.55);

  color: var(--color-amber);
  font-family: var(--font-fa);
  font-size: 0.65rem;
}

/* =========================================================
   SIDEBAR LOCATIONS
   ========================================================= */

.loc-list {
  min-height: 0;
  overflow: hidden;

  display: grid;
  align-content: start;
  gap: 0.35rem;
}

.loc-entry {
  min-height: 0;
  overflow: hidden;

  padding: 0.38rem 0.5rem;

  border: 1px solid var(--color-current);
  border-radius: 7px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 70%,
    transparent
  );

  color: var(--color-pearl);
  font-family: var(--font-fa);
  font-size: clamp(0.64rem, 0.7vw, 0.72rem);

  text-overflow: ellipsis;
  white-space: nowrap;
  cursor: pointer;

  transition:
    border-color 150ms ease,
    background 150ms ease,
    transform 150ms ease;
}

.loc-entry:hover {
  border-color: var(--color-teal);
  background: color-mix(
    in srgb,
    var(--color-teal) 8%,
    var(--color-abyss)
  );
  transform: translateX(-2px);
}

/* =========================================================
   ACTION TOOLBAR
   ========================================================= */

.action-toolbar {
  position: relative;
  z-index: 30;

  min-height: 0;
  height: var(--toolbar-height);

  display: flex;
  align-items: center;
  gap: 0.4rem;

  padding: 0.35rem 0.75rem;

  overflow-x: auto;
  overflow-y: visible;

  border-top: 1px solid var(--panel-border);
  border-bottom: 1px solid var(--panel-border);

  background: color-mix(
    in srgb,
    var(--color-trench) 84%,
    var(--color-abyss)
  );

  font-family: var(--font-fa);
  white-space: nowrap;

  scrollbar-width: thin;
  scrollbar-color: var(--color-current) transparent;
}

.action-toolbar::-webkit-scrollbar {
  height: 4px;
}

.action-toolbar::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: var(--color-current);
}

.btn-outline,
.race-btn {
  flex: 0 0 auto;

  min-height: 30px;
  padding: 0.25rem 0.58rem;

  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 0.22rem;

  border: 1px solid var(--color-teal);
  border-radius: 7px;

  background: color-mix(
    in srgb,
    var(--color-teal) 4%,
    transparent
  );

  color: var(--color-teal);
  font-family: var(--font-fa);
  font-size: 0.72rem;
  cursor: pointer;

  transition:
    background 150ms ease,
    color 150ms ease,
    border-color 150ms ease,
    transform 150ms ease;
}

.btn-outline:hover:not(:disabled),
.race-btn:hover {
  background: color-mix(
    in srgb,
    var(--color-teal) 13%,
    transparent
  );
  transform: translateY(-1px);
}

.btn-outline:disabled {
  opacity: 0.3;
  cursor: not-allowed;
}

.race-btn.selected {
  border-color: var(--color-amber);
  background: color-mix(
    in srgb,
    var(--color-amber) 10%,
    transparent
  );
  color: var(--color-amber);
}

.mini-label {
  color: var(--color-pearl-dim);
  font-size: 0.74rem;
}

.action-error {
  overflow: hidden;
  margin: 0;
  margin-inline-start: auto;

  color: var(--color-amber);
  font-size: 0.7rem;

  text-overflow: ellipsis;
  white-space: nowrap;
}

/* =========================================================
   PLAYER STRIP
   ========================================================= */

.seats-strip {
  min-height: 0;
  overflow: hidden;

  display: grid;
  grid-template-columns: repeat(
    auto-fit,
    minmax(min(210px, 100%), 1fr)
  );
  gap: 0.55rem;

  padding: 0.55rem 0.65rem;

  background: color-mix(
    in srgb,
    var(--color-abyss) 92%,
    black
  );
}

.seat-block {
  min-height: 0;
  overflow: hidden;

  display: grid;
  grid-template-rows: auto minmax(0, 1fr);

  padding: 0.55rem 0.65rem;

  border: 1px solid var(--panel-border);
  border-radius: 11px;

  background:
    linear-gradient(
      145deg,
      color-mix(in srgb, var(--color-trench) 68%, transparent),
      color-mix(in srgb, var(--color-abyss) 95%, transparent)
    );

  cursor: pointer;

  transition:
    border-color 150ms ease,
    transform 150ms ease,
    box-shadow 150ms ease;
}

.seat-block:hover {
  border-color: var(--color-pearl-dim);
  transform: translateY(-2px);
}

.seat-block.active {
  border-color: var(--color-teal);

  box-shadow:
    inset 0 0 0 1px color-mix(
      in srgb,
      var(--color-teal) 25%,
      transparent
    ),
    0 0 15px color-mix(
      in srgb,
      var(--color-teal) 18%,
      transparent
    );
}

.seat-stats {
  display: flex;
  align-items: center;
  gap: 0.55rem;

  margin-bottom: 0.35rem;

  font-family: var(--font-fa);
  font-size: 0.76rem;
}

.seat-name {
  overflow: hidden;
  margin-inline-end: auto;

  color: var(--color-pearl);
  font-weight: 600;

  text-overflow: ellipsis;
  white-space: nowrap;
}

.seat-stat {
  flex: 0 0 auto;

  display: inline-flex;
  align-items: center;
  gap: 0.18rem;

  color: var(--color-pearl-dim);
  font-family: var(--font-mono);
  font-size: 0.7rem;
}

.seat-block :deep(.tableau) {
  min-height: 0;
  overflow: hidden;
}

/* =========================================================
   HAND
   ========================================================= */

.hand-dock {
  min-height: 0;
  overflow: hidden;

  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: center;
  gap: 0.8rem;
  position: relative;
  z-index: 20;
  padding: 0.3rem 0.8rem;

  border-top: 1px solid var(--panel-border);

  background:
    linear-gradient(
      180deg,
      color-mix(in srgb, var(--color-trench) 92%, var(--color-abyss)),
      color-mix(in srgb, var(--color-abyss) 88%, black)
    );

  box-shadow: 0 -8px 24px rgba(0, 0, 0, 0.14);
}

.hand-label {
  flex-shrink: 0;

  padding: 0.3rem 0.55rem;

  border: 1px solid var(--panel-border);
  border-radius: 7px;

  color: var(--color-pearl-dim);
  font-family: var(--font-fa);
  font-size: 0.7rem;
  white-space: nowrap;
}

.hand-fan {
  min-width: 0;
  min-height: 0;
  height: 100%;
  overflow: visible;

  display: flex;
  align-items: flex-end;
  justify-content: center;

  padding-top: 0.15rem;
}

.fan-slot {
  flex: 0 0 auto;

  margin-inline-start: clamp(-38px, -2.6vw, -24px);

  transform:
    rotate(
      calc(
        (var(--i) - (var(--n) - 1) / 2) * 3deg
      )
    )
    scale(clamp(0.68, 10vh, 0.88));

  transform-origin: center bottom;

  transition:
    transform 150ms ease,
    filter 150ms ease;

  will-change: transform;
}

.fan-slot:first-child {
  margin-inline-start: 0;
}

.fan-slot.group-start {
  margin-inline-start: 3px;
}

.fan-slot:hover {
  z-index: 20;

  transform:
    rotate(0deg)
    scale(clamp(0.82, 11.5vh, 1))
    translateY(-7px);

  filter: brightness(1.08);
}

.empty-hand-note {
  margin: auto;

  color: var(--color-pearl-dim);
  font-family: var(--font-fa);
  font-size: 0.75rem;
}

/* =========================================================
   TOAST AND LOADING
   ========================================================= */

.toast {
  position: fixed;
  top: 0.75rem;
  left: 50%;

  z-index: 200;

  max-width: min(480px, calc(100vw - 2rem));
  padding: 0.55rem 1rem;

  transform: translateX(-50%);

  border: 1px solid var(--color-amber);
  border-radius: 9px;

  background: color-mix(
    in srgb,
    var(--color-trench) 96%,
    black
  );

  box-shadow:
    0 10px 30px rgba(0, 0, 0, 0.35),
    0 0 15px color-mix(
      in srgb,
      var(--color-amber) 20%,
      transparent
    );

  color: var(--color-amber);
  font-family: var(--font-fa);
  font-size: 0.8rem;
  text-align: center;
}

.loading {
  width: 100%;
  height: 100vh;
  height: 100dvh;

  display: flex;
  align-items: center;
  justify-content: center;

  overflow: hidden;

  background: var(--color-abyss);
  color: var(--color-pearl-dim);
  font-family: var(--font-fa);
}

/* =========================================================
   RESPONSIVE COMPACTION
   ========================================================= */

@media (max-width: 1100px) {
  .board {
    --sidebar-width: 160px;
    --players-height: clamp(108px, 15vh, 140px);
    --hand-height: clamp(140px, 19vh, 170px);
  }

  .board-main {
    gap: 0.4rem;
    padding: 0.4rem;
    position: relative;
    z-index: 1;
  }

  .zone {
    padding: 0.5rem;
  }

  .zone-court .slot-row {
    grid-template-columns: repeat(6, minmax(58px, 1fr));
    gap: 0.35rem;
  }

  .zone-track .slot-row {
    grid-template-columns: repeat(7, minmax(50px, 1fr));
    gap: 0.3rem;
  }

  .council-chip {
    min-width: 30px;
    padding-inline: 0.25rem;
  }

  .seats-strip {
    gap: 0.4rem;
    padding: 0.4rem;
    position: relative;
    z-index: 2;
  }

  .seat-block {
    padding: 0.4rem 0.5rem;
  }
}

@media (max-width: 800px) {
  .board {
    --topbar-height: 40px;
    --sidebar-width: 130px;
    --players-height: 108px;
    --hand-height: 132px;
  }

  .topbar {
    padding-inline: 0.65rem;
    font-size: 0.72rem;
  }

  .board-main {
    grid-template-columns: minmax(0, 1fr) var(--sidebar-width);
  }

  .zone-sidebar {
    grid-template-rows: 115px minmax(0, 1fr);
  }

  .council-inline {
    gap: 0.2rem;
  }

  .council-chip {
    min-width: 25px;
    border: none;
    background: transparent;
  }

  .council-chip :deep(svg) {
    width: 12px;
    height: 12px;
  }

  .zone-court .slot-row {
    grid-template-columns: repeat(6, minmax(42px, 1fr));
    gap: 0.2rem;
  }

  .zone-track .slot-row {
    grid-template-columns: repeat(7, minmax(36px, 1fr));
    gap: 0.18rem;
  }

  .seats-strip {
    grid-template-columns: repeat(
      auto-fit,
      minmax(145px, 1fr)
    );
  }

  .seat-stats {
    gap: 0.3rem;
    font-size: 0.68rem;
  }

  .seat-stat {
    font-size: 0.62rem;
  }

  .action-toolbar {
    padding-inline: 0.4rem;
  }

  .btn-outline,
  .race-btn {
    min-height: 27px;
    padding-inline: 0.4rem;
    font-size: 0.65rem;
  }
}

/*
  Very short laptop screens such as 1366×768 with browser UI visible.
*/
@media (max-height: 760px) {
  .board {
    --topbar-height: 38px;
    --players-height: 112px;
    --hand-height: 138px;
  }

  .board-main {
    gap: 0.35rem;
    padding: 0.35rem;
  }

  .zone {
    padding: 0.45rem;
  }

  .court-header {
    margin-bottom: 0.3rem;
  }

  .zone-label {
    margin-bottom: 0.25rem;
  }

  .action-toolbar {
    height: var(--toolbar-height);
    padding-block: 0.3rem;
  }

  .seats-strip {
    padding-block: 0.35rem;
  }

  .seat-block {
    padding-block: 0.35rem;
  }

  .seat-stats {
    margin-bottom: 0.2rem;
  }
}
.undo-btn { background: transparent; border: 1px solid var(--color-pearl-dim); color: var(--color-pearl-dim); border-radius: 6px; padding: 0.3rem 0.7rem; font-family: var(--font-fa); font-size: 0.78rem; cursor: pointer; }
.undo-btn:hover { border-color: var(--color-teal); color: var(--color-teal); }
</style>  