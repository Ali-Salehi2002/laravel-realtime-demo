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
import { makeEcho } from '../echo';
import { findMySeat } from '../seatIdentity';
import { sendAction, registerHandUpdater } from '../gameActions';
import BuyOfferStrip from '../Components/BuyOfferStrip.vue';

const props = defineProps({ roomCode: String, seatNames: Object });

const state = ref(null);
const gameStatus = ref('active');
const hand = ref([]);
const lordDefs = ref({});
const mySeat = ref(findMySeat(props.roomCode));
const actionError = ref('');
const recruitTarget = ref(null);
let echo;

const RACES = ['octopus', 'crab', 'seahorse', 'jellyfish', 'nautilus'];
const RACE_ICONS = {
  octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse',
  jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell',
};

function padSlots(arr, size) {
  const out = [...(arr || [])];
  while (out.length < size) out.push(null);
  return out;
}

async function loadState() {
  const res = await fetch(`/rooms/${props.roomCode}/state`);
  const data = await res.json();
  state.value = data.state;
  gameStatus.value = data.status;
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
  registerHandUpdater((h) => { hand.value = h; });

  await Promise.all([loadState(), loadHand(), loadLordDefs()]);

  echo = makeEcho(mySeat.value?.token ?? null);
  echo.channel(`games.${props.roomCode}`).listen('.state.updated', (e) => {
    state.value = e.state;
    gameStatus.value = e.status;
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

function seatLabel(seatIndex) { return props.seatNames?.[seatIndex] || `بازیکن ${seatIndex + 1}`; }
function raceIcon(race) { return RACE_ICONS[race]; }

function openRecruit(slug) {
  if (canRecruitNow.value && slug) recruitTarget.value = slug;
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
  <div v-if="state" class="board">
    <header class="topbar">
      <span class="room-tag">{{ roomCode }}</span>
      <span class="turn-indicator" :class="{ mine: isMyTurn }">
        نوبت: {{ seatLabel(activeSeatIndex) }} — {{ state.turn.phase }}
      </span>
      <ThreatGauge :position="state.board.threat_track_position" />
    </header>

    <div class="board-main">
      <section class="zone zone-court">
        <h2 class="zone-label">دربار <span class="deck-count">پشته: {{ state.board.lord_deck_count }}</span></h2>
        <div class="slot-row">
          <div v-for="(slug, i) in courtSlots" :key="'court-' + i"
               class="slot lord-slot" :class="{ filled: slug, selectable: slug && canRecruitNow }"
               @click="openRecruit(slug)">
            <LordCard v-if="slug" v-bind="lordDefs[slug] || { name_fa: slug }" />
            <span v-else class="slot-index">{{ i + 1 }}</span>
          </div>
        </div>
      </section>

      <section class="zone zone-track">
        <h2 class="zone-label">مسیر اکتشاف <span class="deck-count">پشته: {{ state.board.exploration_deck_count }}</span></h2>
        <div class="slot-row">
          <div v-for="(entry, i) in trackSlots" :key="'track-' + i" class="slot card-slot" :class="{ filled: entry }">
            <GameCard v-if="entry" :race="entry.card.race ?? null" :value="entry.card.value ?? null" :type="entry.card.type" />
            <span v-else class="slot-index">{{ i + 1 }}</span>
          </div>
        </div>

        <BuyOfferStrip
          v-if="state.pending?.type === 'ally_buy_offer'"
          :state="state" :mySeat="mySeat" :roomCode="roomCode" :seatLabel="seatLabel"
        />
      </section>

      <section class="zone zone-council">
        <h2 class="zone-label">شورا</h2>
        <div class="pile-row">
          <div v-for="race in RACES" :key="race" class="pile">
            <Icon :icon="raceIcon(race)" width="28" height="28" :style="{ color: `var(--race-${race})` }" />
            <span class="pile-count">{{ state.board.council[race] }}</span>
          </div>
        </div>
      </section>

      <section class="zone zone-locations">
        <h2 class="zone-label">مناطق <span class="deck-count">پشته: {{ state.board.location_deck_count }}</span></h2>
        <div class="slot-row">
          <div v-for="(slug, i) in padSlots(state.board.available_locations, 1)" :key="'loc-' + i" class="slot loc-slot" :class="{ filled: slug }">
            <span v-if="slug" class="loc-name">{{ slug }}</span>
            <span v-else class="slot-index">—</span>
          </div>
        </div>
      </section>
    </div>

    <section class="seats-strip">
      <div v-for="sp in state.seats_public" :key="sp.seat_index" class="seat-chip" :class="{ active: sp.seat_index === activeSeatIndex }">
        <span class="seat-name">{{ seatLabel(sp.seat_index) }}</span>
        <span class="seat-stat"><Icon icon="mdi:circle-outline" width="12" height="12" /> {{ sp.pearls }}</span>
        <span class="seat-stat"><Icon icon="mdi:key" width="12" height="12" /> {{ sp.keys_held }}</span>
        <span class="seat-stat">🏰 {{ sp.controlled_locations.length }}</span>
      </div>
    </section>

    <section v-if="mySeat" class="hand-dock">
      <div class="hand-header">
        <span class="hand-label">دست شما — {{ seatLabel(mySeat.seatIndex) }}</span>

        <template v-if="isMyTurn && state.turn.phase === 'plot_at_court'">
          <button class="btn-outline small" :disabled="!canPlot" @click="doPlot">نشستن در دربار</button>
          <button v-for="race in availableCouncilRaces" :key="race" class="race-btn small" @click="doRequestSupport(race)">
            <Icon :icon="raceIcon(race)" width="14" height="14" /> {{ state.board.council[race] }}
          </button>
        </template>
        <span v-else-if="!isMyTurn" class="mini-label">منتظر نوبت خود بمانید</span>
      </div>

      <ActivatedPowersPanel v-if="isMyTurn && state.turn.phase === 'plot_at_court'" :state="state" :hand="hand" :mySeat="mySeat" :roomCode="roomCode" />
      <ExplorePanel :state="state" :mySeat="mySeat" :roomCode="roomCode" :isMyTurn="isMyTurn" />
      <p v-if="actionError" class="action-error">{{ actionError }}</p>

      <div class="hand-fan">
        <div v-for="(card, i) in hand" :key="card.id" class="fan-slot" :style="{ '--i': i, '--n': hand.length }">
          <GameCard :race="card.race" :value="card.value" type="ally" />
        </div>
        <p v-if="!hand.length" class="empty-hand-note">دست شما خالی است</p>
      </div>
    </section>

    <ControlLocationPanel v-if="showControlLocation" :state="state" :lordDefs="lordDefs" :mySeat="mySeat" :roomCode="roomCode" />
    <PendingInteractionOverlay
      v-if="state.pending && state.pending.type !== 'ally_buy_offer'"
      :pending="state.pending" :state="state" :mySeat="mySeat" :lordDefs="lordDefs" :roomCode="roomCode" :hand="hand"
    />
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
    <ScoreboardOverlay v-if="gameStatus === 'finished' && state.final_scores" :finalScores="state.final_scores" :winnerSeat="state.winner_seat" :seatNames="seatNames" />
  </div>
  <div v-else class="loading">در حال بارگذاری...</div>
</template>

<style scoped>
.board {
  height: 100vh;
  display: flex;
  flex-direction: column;
  background: var(--color-abyss);
  color: var(--color-pearl);
  overflow: hidden;
}

.topbar {
  flex: 0 0 auto;
  display: flex; align-items: center; gap: 1.5rem;
  padding: 0.75rem 1.5rem;
  border-bottom: 1px solid var(--color-current);
  font-family: var(--font-mono);
}
.room-tag { color: var(--color-teal); }
.turn-indicator { color: var(--color-pearl-dim); }
.turn-indicator.mine { color: var(--color-amber); font-weight: 600; }

.board-main {
  flex: 1 1 auto;
  min-height: 0;
  display: grid;
  grid-template-columns: 2fr 1fr;
  grid-template-rows: auto 1fr;
  gap: 1px;
  background: var(--color-current);
  overflow: auto;
}

.zone {
  background: var(--color-abyss);
  padding: 1rem 1.25rem;
}
.zone-court { grid-column: 1 / 3; }
.zone-track { grid-column: 1; }
.zone-council { grid-column: 2; }
.zone-locations { grid-column: 2; }

.zone-label {
  font-family: var(--font-fa); font-size: 0.8rem; color: var(--color-pearl-dim);
  margin-bottom: 0.6rem; display: flex; justify-content: space-between;
}
.deck-count { font-family: var(--font-mono); font-size: 0.7rem; color: var(--color-pearl-dim); }

.slot-row { display: flex; gap: 0.6rem; flex-wrap: wrap; }

.slot {
  display: flex; align-items: center; justify-content: center;
  border: 1.5px dashed var(--color-current);
  border-radius: 10px;
  color: var(--color-pearl-dim);
}
.lord-slot { width: 96px; height: 132px; }
.card-slot { width: 88px; height: 124px; }
.loc-slot { width: 140px; height: 80px; }
.slot.filled { border-style: solid; border-color: transparent; }
.slot.selectable { cursor: pointer; transition: transform 0.15s ease; }
.slot.selectable:hover { transform: translateY(-4px); }
.slot-index { font-family: var(--font-mono); font-size: 0.9rem; opacity: 0.4; }
.loc-name { font-family: var(--font-fa); font-size: 0.8rem; color: var(--color-pearl); }

.pile-row { display: flex; gap: 1rem; }
.pile { display: flex; flex-direction: column; align-items: center; gap: 0.3rem; }
.pile-count { font-family: var(--font-mono); font-size: 0.8rem; color: var(--color-pearl-dim); }

.seats-strip {
  flex: 0 0 auto;
  display: flex; gap: 0.75rem; padding: 0.6rem 1.5rem;
  border-top: 1px solid var(--color-current);
  overflow-x: auto;
}
.seat-chip {
  display: flex; align-items: center; gap: 0.6rem;
  border: 1px solid var(--color-current); border-radius: 999px;
  padding: 0.3rem 0.9rem; font-family: var(--font-fa); font-size: 0.78rem;
  white-space: nowrap;
}
.seat-chip.active { border-color: var(--color-teal); box-shadow: 0 0 8px rgba(53, 216, 196, 0.3); }
.seat-stat { display: flex; align-items: center; gap: 0.2rem; font-family: var(--font-mono); color: var(--color-pearl-dim); }

.hand-dock {
  flex: 0 0 auto;
  border-top: 1px solid var(--color-current);
  background: var(--color-trench);
  padding: 0.75rem 1.5rem 1rem;
  max-height: 42vh;
  overflow-y: auto;
}
.hand-header { display: flex; align-items: center; gap: 0.75rem; margin-bottom: 0.5rem; font-family: var(--font-fa); }
.hand-label { color: var(--color-pearl-dim); font-size: 0.85rem; }
.mini-label { font-size: 0.8rem; color: var(--color-pearl-dim); }
.action-error { color: var(--color-amber); font-size: 0.8rem; margin: 0.4rem 0; }

.hand-fan { display: flex; justify-content: center; padding-top: 0.5rem; min-height: 130px; }
.fan-slot {
  margin-inline-start: -24px;
  transform: rotate(calc((var(--i) - (var(--n) - 1) / 2) * 6deg));
  transition: transform 0.15s ease;
}
.fan-slot:first-child { margin-inline-start: 0; }
.fan-slot:hover { transform: rotate(calc((var(--i) - (var(--n) - 1) / 2) * 6deg)) translateY(-14px); z-index: 5; }
.empty-hand-note { font-family: var(--font-fa); color: var(--color-pearl-dim); font-size: 0.85rem; align-self: center; }

.btn-outline, .race-btn {
  background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal);
  border-radius: 8px; padding: 0.4rem 0.8rem; font-family: var(--font-fa); cursor: pointer;
  display: inline-flex; align-items: center; gap: 0.3rem;
}
.btn-outline.small, .race-btn.small { padding: 0.3rem 0.6rem; font-size: 0.78rem; }
.btn-outline:disabled { opacity: 0.3; cursor: not-allowed; }

.loading { padding: 2rem; color: var(--color-pearl-dim); font-family: var(--font-fa); min-height: 100vh; display: flex; align-items: center; justify-content: center; }

@media (max-width: 900px) {
  .board-main { grid-template-columns: 1fr; grid-template-rows: auto auto auto auto; }
  .zone-court, .zone-track, .zone-council, .zone-locations { grid-column: 1; }
}
.slot.offered {
  border-color: var(--color-amber) !important;
  box-shadow: 0 0 14px rgba(255, 155, 74, 0.5);
}
</style>