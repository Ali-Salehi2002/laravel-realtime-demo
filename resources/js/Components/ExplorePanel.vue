<script setup>
import { computed, ref } from 'vue';
import { sendAction } from '../gameActions';

const props = defineProps({
  state: { type: Object, required: true },
  mySeat: { type: Object, default: null },
  roomCode: { type: String, required: true },
  isMyTurn: { type: Boolean, required: true },
});

const error = ref('');
const busy = ref(false);

async function run(action, input) {
  error.value = '';
  busy.value = true;

  try {
    await sendAction(
      props.roomCode,
      props.mySeat,
      action,
      input,
    );
  } catch (e) {
    error.value = e.message;
  } finally {
    busy.value = false;
  }
}

const lastEntry = computed(() => {
  const track = props.state.board.exploration_track;

  return track?.length
    ? track[track.length - 1]
    : null;
});

const showStart = computed(
  () =>
    props.isMyTurn &&
    props.state.turn.phase === 'plot_at_court',
);

const canStart = computed(
  () => props.state.board.exploration_deck_count > 0,
);

const midExplore = computed(
  () =>
    props.isMyTurn &&
    props.state.turn.phase === 'exploring' &&
    !props.state.pending &&
    Boolean(lastEntry.value),
);

const isMonster = computed(
  () =>
    midExplore.value &&
    lastEntry.value.card.type === 'monster' &&
    lastEntry.value.status !== 'fought',
);

const isUnsoldAlly = computed(
  () =>
    midExplore.value &&
    lastEntry.value.card.type === 'ally' &&
    lastEntry.value.status === 'unsold',
);

const forcedTake = computed(
  () => props.state.turn.forced_take,
);

const forcedFight = computed(
  () => props.state.turn.forced_fight,
);
</script>

<template>
  <div v-if="showStart" class="explore-panel">
    <span class="panel-label">اکتشاف</span>

    <button
      class="btn-outline"
      :disabled="busy || !canStart"
      @click="run('explore')"
    >
      کاوش
    </button>

    <span
      v-if="!canStart"
      class="state-note"
    >
      پشته خالی است
    </span>
  </div>

  <div v-else-if="isMonster" class="explore-panel alert">
    <span class="panel-status monster">
      هیولا ظاهر شد
    </span>

    <div class="row-buttons">
      <button
        class="btn-amber"
        :disabled="busy"
        @click="run('explore_fight')"
      >
        مبارزه
      </button>

      <button
        v-if="!forcedFight"
        class="btn-outline"
        :disabled="busy"
        @click="run('explore_continue')"
      >
        ادامه کاوش
      </button>
    </div>
  </div>

  <div
    v-else-if="isUnsoldAlly"
    class="explore-panel alert"
  >
    <span class="panel-status ally">
      متحد فروخته نشد
    </span>

    <div class="row-buttons">
      <button
        class="btn-amber"
        :disabled="busy"
        @click="run('explore_take_free')"
      >
        برداشتن رایگان
      </button>

      <button
        v-if="!forcedTake"
        class="btn-outline"
        :disabled="busy"
        @click="run('explore_continue')"
      >
        ادامه کاوش
      </button>
    </div>
  </div>

  <p v-if="error" class="action-error">
    {{ error }}
  </p>
</template>

<style scoped>
.explore-panel {
  flex: 0 0 auto;

  display: inline-flex;
  align-items: center;
  gap: 0.4rem;

  min-height: 32px;
  padding: 0.2rem 0.3rem;

  border-radius: 8px;

  font-family: var(--font-fa);
  white-space: nowrap;
}

.explore-panel.alert {
  border: 1px solid color-mix(
    in srgb,
    var(--color-current) 78%,
    transparent
  );

  background: color-mix(
    in srgb,
    var(--color-abyss) 60%,
    transparent
  );
}

.panel-label,
.state-note {
  color: var(--color-pearl-dim);
  font-size: 0.67rem;
}

.panel-status {
  display: inline-flex;
  align-items: center;
  gap: 0.3rem;

  padding: 0.22rem 0.45rem;

  border: 1px solid;
  border-radius: 999px;

  font-size: 0.66rem;
}

.panel-status::before {
  content: "";

  width: 6px;
  height: 6px;

  border-radius: 50%;
  background: currentColor;
  box-shadow: 0 0 6px currentColor;
}

.panel-status.monster {
  border-color: color-mix(
    in srgb,
    var(--color-amber) 48%,
    transparent
  );

  background: color-mix(
    in srgb,
    var(--color-amber) 8%,
    transparent
  );

  color: var(--color-amber);
}

.panel-status.ally {
  border-color: color-mix(
    in srgb,
    var(--color-teal) 48%,
    transparent
  );

  background: color-mix(
    in srgb,
    var(--color-teal) 8%,
    transparent
  );

  color: var(--color-teal);
}

.row-buttons {
  display: flex;
  align-items: center;
  gap: 0.35rem;
}

.btn-amber,
.btn-outline {
  min-height: 30px;
  padding: 0.25rem 0.58rem;

  border-radius: 7px;

  font-family: var(--font-fa);
  font-size: 0.7rem;
  font-weight: 600;

  cursor: pointer;
  white-space: nowrap;

  transition:
    transform 150ms ease,
    filter 150ms ease,
    background 150ms ease,
    box-shadow 150ms ease;
}

.btn-amber {
  border: 1px solid var(--color-amber);

  background: var(--color-amber);
  color: var(--color-abyss);

  box-shadow: 0 4px 10px color-mix(
    in srgb,
    var(--color-amber) 13%,
    transparent
  );
}

.btn-outline {
  border: 1px solid var(--color-teal);

  background: color-mix(
    in srgb,
    var(--color-teal) 4%,
    transparent
  );

  color: var(--color-teal);
}

.btn-amber:hover:not(:disabled),
.btn-outline:hover:not(:disabled) {
  transform: translateY(-1px);
  filter: brightness(1.07);
}

.btn-outline:hover:not(:disabled) {
  background: color-mix(
    in srgb,
    var(--color-teal) 12%,
    transparent
  );
}

.btn-amber:disabled,
.btn-outline:disabled {
  opacity: 0.35;
  cursor: not-allowed;
  box-shadow: none;
}

.action-error {
  flex: 0 1 auto;
  overflow: hidden;

  margin: 0;

  color: var(--color-amber);
  font-family: var(--font-fa);
  font-size: 0.68rem;

  text-overflow: ellipsis;
  white-space: nowrap;
}

@media (max-width: 700px) {
  .panel-label,
  .state-note {
    display: none;
  }

  .explore-panel {
    padding-inline: 0;
  }

  .panel-status {
    max-width: 115px;
    overflow: hidden;

    text-overflow: ellipsis;
  }

  .btn-amber,
  .btn-outline {
    padding-inline: 0.42rem;
    font-size: 0.64rem;
  }
}
</style>