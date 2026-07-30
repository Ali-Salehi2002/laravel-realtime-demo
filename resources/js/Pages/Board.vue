<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { Icon } from '@iconify/vue';
import GameCard from '../Components/GameCard.vue';
import LordCard from '../Components/LordCard.vue';
import ThreatGauge from '../Components/ThreatGauge.vue';
import { makeEcho } from '../echo';
import { findMySeat } from '../seatIdentity';
import { sendAction } from '../gameActions';
import ExplorePanel from '../Components/ExplorePanel.vue';
import PendingInteractionOverlay from '../Components/PendingInteractionOverlay.vue';
import RecruitLordPanel from '../Components/RecruitLordPanel.vue';
import ControlLocationPanel from '../Components/ControlLocationPanel.vue';
import ScoreboardOverlay from '../Components/ScoreboardOverlay.vue';

const gameStatus = ref('active');
const props = defineProps({ roomCode: String, seatNames: Object });
const state = ref(null);
const hand = ref([]);
const lordDefs = ref({});
const mySeat = ref(findMySeat(props.roomCode));
const actionError = ref('');
let echo;
const recruitTarget = ref(null);
const canRecruitNow = computed(() => isMyTurn.value && state.value?.turn?.phase === 'plot_at_court');

const showControlLocation = computed(() =>
  isMyTurn.value && state.value?.turn?.phase === 'must_control_location'
);

const armedSelfDiscount = computed(() => {
  if (!state.value || !mySeat.value) return 0;
  const armed = state.value.armed_abilities.find(
    (a) => a.fires_on === 'self_recruit_lord' && a.owner_seat === mySeat.value.seatIndex
  );
  return armed ? armed.params.amount : 0;
});

function openRecruit(slug) {
  if (canRecruitNow.value) recruitTarget.value = slug;
}

async function loadState() {
  const res = await fetch(`/rooms/${props.roomCode}/state`);
  state.value = (await res.json()).state;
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
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
    },
    body: JSON.stringify({ seat_index: mySeat.value.seatIndex, rejoin_token: mySeat.value.token }),
  });
  hand.value = (await res.json()).hand;
}

async function loadLordDefs() {
  lordDefs.value = await (await fetch('/lords')).json();
}

onMounted(async () => {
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

const myPearls = computed(() => {
  if (!state.value || !mySeat.value) return 0;
  const sp = state.value.seats_public.find((s) => s.seat_index === mySeat.value.seatIndex);
  return sp ? sp.pearls : 0;
});

const canPlot = computed(() =>
  state.value && state.value.board.court.length < 6 &&
  state.value.board.lord_deck_count > 0 && myPearls.value >= 1
);

const availableCouncilRaces = computed(() => {
  if (!state.value) return [];
  return Object.entries(state.value.board.council).filter(([, count]) => count > 0).map(([race]) => race);
});

function seatLabel(seatIndex) { return props.seatNames?.[seatIndex] || `بازیکن ${seatIndex + 1}`; }

function raceIcon(race) {
  const map = {
    octopus: 'game-icons:octopus', crab: 'game-icons:crab', seahorse: 'game-icons:seahorse',
    jellyfish: 'game-icons:jellyfish', nautilus: 'game-icons:nautilus-shell',
  };
  return map[race];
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

    <section class="court">
      <h2 class="section-label">دربار</h2>
      <div class="row">
        <div
          v-for="slug in state.board.court" :key="slug"
          class="lord-slot" :class="{ selectable: canRecruitNow }"
          @click="openRecruit(slug)"
        >
          <LordCard v-bind="lordDefs[slug] || { name_fa: slug }" />
        </div>
      </div>
    </section>

    <section v-if="state.board.exploration_track?.length" class="track">
      <h2 class="section-label">مسیر اکتشاف</h2>
      <div class="row">
        <GameCard
          v-for="(entry, i) in state.board.exploration_track"
          :key="i"
          :race="entry.card.race ?? null"
          :value="entry.card.value ?? null"
          :type="entry.card.type"
        />
      </div>
    </section>

    <section v-if="mySeat" class="hand">
      <h2 class="section-label">دست شما</h2>
      <div class="row">
        <GameCard v-for="card in hand" :key="card.id" :race="card.race" :value="card.value" type="ally" />
      </div>
    </section>

    <section v-if="mySeat" class="actions">
      <template v-if="isMyTurn && state.turn.phase === 'plot_at_court'">
        <button class="btn-outline" :disabled="!canPlot" @click="doPlot">نشستن در دربار</button>
        <div class="request-support">
          <p class="mini-label">درخواست حمایت:</p>
          <button v-for="race in availableCouncilRaces" :key="race" class="race-btn" @click="doRequestSupport(race)">
            <Icon :icon="raceIcon(race)" width="16" height="16" /> ({{ state.board.council[race] }})
          </button>
        </div>
      </template>

      <ExplorePanel :state="state" :mySeat="mySeat" :roomCode="roomCode" :isMyTurn="isMyTurn" />

      <p v-if="!isMyTurn" class="mini-label">منتظر نوبت خود بمانید</p>
      <p v-if="actionError" class="action-error">{{ actionError }}</p>
    </section>

    <ControlLocationPanel
      v-if="showControlLocation"
      :state="state"
      :lordDefs="lordDefs"
      :mySeat="mySeat"
      :roomCode="roomCode"
    />

    <PendingInteractionOverlay
      v-if="state.pending"
      :pending="state.pending"
      :state="state"
      :mySeat="mySeat"
      :lordDefs="lordDefs"
      :roomCode="roomCode"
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
      :hasMasterOfMagic="state.seats_public.find(s => s.seat_index === mySeat.seatIndex)?.recruited_lords.some(rl => rl.lord_slug === 'master_of_magic' && rl.status === 'free')"
      @close="recruitTarget = null"
    />

    <PendingInteractionOverlay
      v-if="state.pending"
      :pending="state.pending"
      :state="state"
      :mySeat="mySeat"
      :lordDefs="lordDefs"
      :roomCode="roomCode"
      :hand="hand"
    />

    <ScoreboardOverlay
      v-if="gameStatus === 'finished' && state.final_scores"
      :finalScores="state.final_scores"
      :winnerSeat="state.winner_seat"
      :seatNames="seatNames"
    />

    <section class="seats">
      <div
        v-for="sp in state.seats_public"
        :key="sp.seat_index"
        class="seat-summary"
        :class="{ active: sp.seat_index === activeSeatIndex }"
      >
        <p>{{ seatLabel(sp.seat_index) }}</p>
        <p>مروارید: {{ sp.pearls }} — کلید: {{ sp.keys_held }}</p>
      </div>
    </section>
  </div>
  <div v-else class="loading">در حال بارگذاری...</div>
</template>

<style scoped>
.board { padding: 1.5rem; min-height: 100vh; background: var(--color-abyss); color: var(--color-pearl); }
.topbar { display: flex; align-items: center; gap: 1.5rem; margin-bottom: 1.5rem; font-family: var(--font-mono); }
.room-tag { color: var(--color-teal); }
.turn-indicator { color: var(--color-pearl-dim); }
.turn-indicator.mine { color: var(--color-amber); font-weight: 600; }
.section-label { font-family: var(--font-fa); font-size: 0.85rem; color: var(--color-pearl-dim); margin-bottom: 0.5rem; }
.row { display: flex; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 1.5rem; }
.actions { margin-bottom: 1.5rem; font-family: var(--font-fa); }
.request-support { display: flex; align-items: center; gap: 0.5rem; margin-top: 0.75rem; flex-wrap: wrap; }
.mini-label { font-size: 0.8rem; color: var(--color-pearl-dim); }
.race-btn, .btn-outline {
  background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal);
  border-radius: 8px; padding: 0.4rem 0.8rem; font-family: var(--font-fa); cursor: pointer;
  display: inline-flex; align-items: center; gap: 0.3rem;
}
.btn-outline:disabled { opacity: 0.3; cursor: not-allowed; }
.action-error { color: var(--color-amber); font-size: 0.8rem; margin-top: 0.5rem; }
.seats { display: flex; gap: 1rem; flex-wrap: wrap; }
.seat-summary { border: 1px solid var(--color-current); border-radius: 8px; padding: 0.75rem 1rem; font-family: var(--font-fa); font-size: 0.85rem; }
.seat-summary.active { border-color: var(--color-teal); box-shadow: 0 0 8px rgba(53, 216, 196, 0.3); }
.loading { padding: 2rem; color: var(--color-pearl-dim); font-family: var(--font-fa); }
.lord-slot.selectable { cursor: pointer; transition: transform 0.15s ease; }
.lord-slot.selectable:hover { transform: translateY(-4px); }
</style>