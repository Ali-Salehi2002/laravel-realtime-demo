<script setup>
import { computed, ref } from 'vue';
import GameCard from './GameCard.vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  hand: { type: Array, required: true },
  mySeat: { type: Object, required: true },
  roomCode: { type: String, required: true },
});

const error = ref('');
const busy = ref(false);
const mode = ref(null);

function hasFreeLord(slug) {
  const seat = props.state.seats_public.find(
    (item) => item.seat_index === props.mySeat.seatIndex,
  );

  return (
    seat?.recruited_lords.some(
      (lord) => lord.lord_slug === slug && lord.status === 'free',
    ) ?? false
  );
}

const usedThisTurn = computed(
  () => props.state.turn.activated_this_turn || [],
);

const showOpportunist = computed(
  () =>
    hasFreeLord('opportunist') &&
    !usedThisTurn.value.includes('opportunist_refresh_court'),
);

const showOracle = computed(
  () =>
    hasFreeLord('oracle') &&
    !usedThisTurn.value.includes('oracle_discard_council'),
);

const showSlaver = computed(
  () =>
    hasFreeLord('slaver') &&
    !usedThisTurn.value.includes('slaver_discard_for_pearls'),
);

const availableCouncilRaces = computed(() =>
  Object.entries(props.state.board.council)
    .filter(([, count]) => count > 0)
    .map(([race]) => race),
);

function toggleMode(nextMode) {
  mode.value = mode.value === nextMode ? null : nextMode;
  error.value = '';
}

async function run(action, input) {
  error.value = '';
  busy.value = true;

  try {
    await sendAction(props.roomCode, props.mySeat, action, input);
    mode.value = null;
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}
</script>

<template>
  <div
    v-if="showOpportunist || showOracle || showSlaver"
    class="activated-panel"
  >
    <div class="toggle-row">
      <span class="powers-label">قدرت لردها</span>

      <button
        v-if="showOpportunist"
        class="power-btn"
        :class="{ active: mode === 'opportunist' }"
        :disabled="busy"
        @click="toggleMode('opportunist')"
      >
        فرصت‌طلب
      </button>

      <button
        v-if="showOracle"
        class="power-btn"
        :class="{ active: mode === 'oracle' }"
        :disabled="busy"
        @click="toggleMode('oracle')"
      >
        پیشگو
      </button>

      <button
        v-if="showSlaver"
        class="power-btn"
        :class="{ active: mode === 'slaver' }"
        :disabled="busy"
        @click="toggleMode('slaver')"
      >
        برده‌دار
      </button>
    </div>

    <div v-if="mode" class="power-popover">
      <div class="popover-header">
        <p v-if="mode === 'opportunist'" class="popover-title">
          لردی را برای جایگزینی انتخاب کنید
        </p>

        <p v-else-if="mode === 'oracle'" class="popover-title">
          نژادی را از شورای متحدان دور بریزید
        </p>

        <p v-else class="popover-title">
          کارتی را با دو مروارید مبادله کنید
        </p>

        <button
          class="close-btn"
          type="button"
          :disabled="busy"
          @click="mode = null"
        >
          ×
        </button>
      </div>

      <div v-if="mode === 'opportunist'" class="target-row">
        <button
          v-for="slug in state.board.court"
          :key="slug"
          class="target-btn"
          :disabled="busy"
          @click="
            run('opportunist_refresh_court', {
              lord_slug: slug,
            })
          "
        >
          {{ slug }}
        </button>

        <p v-if="!state.board.court.length" class="empty-note">
          هیچ لردی در دربار نیست
        </p>
      </div>

      <div v-else-if="mode === 'oracle'" class="target-row">
        <button
          v-for="race in availableCouncilRaces"
          :key="race"
          class="target-btn"
          :disabled="busy"
          @click="
            run('oracle_discard_council', {
              race,
            })
          "
        >
          {{ race }}
          <span class="target-count">
            {{ state.board.council[race] }}
          </span>
        </button>

        <p v-if="!availableCouncilRaces.length" class="empty-note">
          شورای متحدان خالی است
        </p>
      </div>

      <div v-else-if="mode === 'slaver'" class="cards-scroll">
        <button
          v-for="card in hand"
          :key="card.id"
          class="pickable"
          type="button"
          :disabled="busy"
          @click="
            run('slaver_discard_for_pearls', {
              ally_card_id: card.id,
            })
          "
        >
          <GameCard
            :race="card.race"
            :value="card.value"
            type="ally"
          />
        </button>

        <p v-if="!hand.length" class="empty-note">
          کارتی در دست ندارید
        </p>
      </div>

      <p v-if="error" class="action-error">
        {{ error }}
      </p>
    </div>
  </div>
</template>

<style scoped>
.activated-panel {
  position: relative;
  flex: 0 0 auto;

  display: flex;
  align-items: center;

  font-family: var(--font-fa);
}

.toggle-row {
  display: flex;
  align-items: center;
  gap: 0.35rem;
}

.powers-label {
  color: var(--color-pearl-dim);
  font-size: 0.67rem;
  white-space: nowrap;
}

.power-btn {
  min-height: 30px;
  padding: 0.25rem 0.58rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-teal) 65%,
    var(--color-current)
  );
  border-radius: 7px;

  background: color-mix(
    in srgb,
    var(--color-teal) 4%,
    transparent
  );

  color: var(--color-teal);
  font-family: var(--font-fa);
  font-size: 0.7rem;
  cursor: pointer;
  white-space: nowrap;

  transition:
    color 150ms ease,
    background 150ms ease,
    border-color 150ms ease,
    transform 150ms ease;
}

.power-btn:hover:not(:disabled) {
  background: color-mix(
    in srgb,
    var(--color-teal) 13%,
    transparent
  );

  transform: translateY(-1px);
}

.power-btn.active {
  border-color: var(--color-amber);

  background: color-mix(
    in srgb,
    var(--color-amber) 10%,
    transparent
  );

  color: var(--color-amber);
}

.power-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.power-popover {
  position: absolute;
  right: 0;
  bottom: calc(100% + 0.65rem);
  z-index: 80;

  width: min(540px, calc(100vw - 1.5rem));
  min-width: 280px;
  max-height: min(310px, 45dvh);
  overflow: hidden;

  padding: 0.7rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 70%,
    var(--color-teal) 30%
  );
  border-radius: 12px;

  background:
    linear-gradient(
      145deg,
      color-mix(
        in srgb,
        var(--color-trench) 95%,
        var(--color-teal) 5%
      ),
      color-mix(
        in srgb,
        var(--color-abyss) 92%,
        var(--color-trench)
      )
    );

  box-shadow:
    0 18px 45px rgba(0, 0, 0, 0.48),
    0 0 18px color-mix(
      in srgb,
      var(--color-teal) 8%,
      transparent
    );
}

.power-popover::after {
  content: "";

  position: absolute;
  right: 28px;
  bottom: -6px;

  width: 11px;
  height: 11px;

  border-right: 1px solid var(--color-current);
  border-bottom: 1px solid var(--color-current);

  background: var(--color-trench);
  transform: rotate(45deg);
}

.popover-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 0.75rem;

  margin-bottom: 0.55rem;
}

.popover-title {
  margin: 0;

  color: var(--color-pearl-dim);
  font-size: 0.74rem;
}

.close-btn {
  width: 25px;
  height: 25px;
  flex: 0 0 auto;

  display: grid;
  place-items: center;

  padding: 0;

  border: 1px solid var(--color-current);
  border-radius: 6px;

  background: transparent;
  color: var(--color-pearl-dim);

  font-size: 1rem;
  line-height: 1;
  cursor: pointer;
}

.close-btn:hover:not(:disabled) {
  border-color: var(--color-amber);
  color: var(--color-amber);
}

.target-row {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  flex-wrap: wrap;

  max-height: 190px;
  overflow-y: auto;
}

.target-btn {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;

  padding: 0.36rem 0.62rem;

  border: 1px solid var(--color-current);
  border-radius: 7px;

  background: color-mix(
    in srgb,
    var(--color-abyss) 72%,
    transparent
  );

  color: var(--color-pearl);
  font-family: var(--font-fa);
  font-size: 0.68rem;
  cursor: pointer;

  transition:
    border-color 150ms ease,
    background 150ms ease,
    color 150ms ease;
}

.target-btn:hover:not(:disabled) {
  border-color: var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 9%,
    var(--color-abyss)
  );

  color: var(--color-teal);
}

.target-btn:disabled {
  opacity: 0.4;
  cursor: not-allowed;
}

.target-count {
  min-width: 19px;
  height: 19px;

  display: inline-grid;
  place-items: center;

  border-radius: 999px;

  background: color-mix(
    in srgb,
    var(--color-teal) 14%,
    transparent
  );

  font-family: var(--font-mono);
  font-size: 0.62rem;
}

.cards-scroll {
  min-width: 0;
  overflow-x: auto;
  overflow-y: hidden;

  display: flex;
  align-items: center;
  gap: 0.45rem;

  padding: 0.35rem 0.25rem 0.55rem;

  scrollbar-width: thin;
  scrollbar-color: var(--color-current) transparent;
}

.cards-scroll::-webkit-scrollbar {
  height: 5px;
}

.cards-scroll::-webkit-scrollbar-thumb {
  border-radius: 999px;
  background: var(--color-current);
}

.pickable {
  flex: 0 0 76px;

  width: 76px;
  aspect-ratio: 92 / 128;

  padding: 3px;

  border: 1px solid transparent;
  border-radius: 9px;

  background: transparent;
  cursor: pointer;

  transition:
    transform 150ms ease,
    border-color 150ms ease,
    box-shadow 150ms ease;
}

.pickable :deep(.game-card) {
  width: 100% !important;
  height: 100% !important;
}

.pickable:hover:not(:disabled) {
  border-color: var(--color-amber);
  transform: translateY(-3px);

  box-shadow: 0 7px 16px rgba(0, 0, 0, 0.28);
}

.pickable:disabled {
  opacity: 0.45;
  cursor: not-allowed;
}

.empty-note {
  margin: 0.4rem auto;

  color: var(--color-pearl-dim);
  font-size: 0.7rem;
}

.action-error {
  margin: 0.55rem 0 0;

  padding: 0.35rem 0.5rem;

  border: 1px solid color-mix(
    in srgb,
    var(--color-amber) 35%,
    transparent
  );
  border-radius: 6px;

  background: color-mix(
    in srgb,
    var(--color-amber) 6%,
    transparent
  );

  color: var(--color-amber);
  font-size: 0.7rem;
}

@media (max-width: 700px) {
  .powers-label {
    display: none;
  }

  .power-popover {
    position: fixed;
    right: 0.5rem;
    bottom: calc(var(--hand-height, 150px) + 3.8rem);
    left: 0.5rem;

    width: auto;
    min-width: 0;
  }

  .power-popover::after {
    display: none;
  }

  .power-btn {
    padding-inline: 0.42rem;
    font-size: 0.64rem;
  }
}
</style>