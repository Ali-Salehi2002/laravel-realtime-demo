<script setup>
import { computed, ref } from 'vue';
import { Icon } from '@iconify/vue';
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
  () =>
    Boolean(props.state.turn.forced_fight) ||
    (
      lastEntry.value?.card?.type === 'monster' &&
      props.state.board.threat_track_position >= 6
    ),
);
</script>

<template>
  <div v-if="showStart" class="explore-panel start">
    <button
      class="primary-board-action explore-action"
      :disabled="busy || !canStart"
      :title="canStart ? 'رو کردن کارت اکتشاف' : 'پشته خالی است'"
      @click="run('explore')"
    >
      <span><Icon icon="mdi:waves-arrow-right" /></span>
      <div>
        <b>کشف اعماق</b>
      </div>
      <em>←</em>
    </button>
  </div>

  <div v-else-if="isMonster" class="explore-panel alert">
    <span class="panel-status monster">
      <Icon icon="mdi:skull-crossbones-outline" /> هیولا ظاهر شد
    </span>

    <div class="row-buttons">
      <button
        class="btn-amber"
        :disabled="busy"
        @click="run('explore_fight')"
      >
        <Icon icon="mdi:sword-cross" /> مبارزه
      </button>

      <button
        v-if="!forcedFight"
        class="btn-outline"
        :disabled="busy"
        @click="run('explore_continue')"
      >
        <Icon icon="mdi:arrow-left" /> ادامه کاوش
      </button>
    </div>
  </div>

  <div
    v-else-if="isUnsoldAlly"
    class="explore-panel alert"
  >
    <span class="panel-status ally" title="متحد فروخته نشد">
      <Icon icon="mdi:account-plus-outline" /> متحد آزاد
    </span>

    <div class="row-buttons">
      <button
        class="btn-amber"
        :disabled="busy"
        @click="run('explore_take_free')"
      >
        <Icon icon="mdi:hand-extended-outline" /> برداشتن رایگان
      </button>

      <button
        v-if="!forcedTake"
        class="btn-outline"
        :disabled="busy"
        @click="run('explore_continue')"
      >
        <Icon icon="mdi:arrow-left" /> ادامه کاوش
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

/* Board 2.0 */
.explore-panel { width:100%; min-height:38px; justify-content:space-between; gap:.45rem; padding:.35rem .42rem; border:1px solid rgba(60,112,118,.28); background:rgba(1,10,14,.4); }
.explore-panel.start { min-height:0; padding:0; border:0; border-radius:0; background:transparent; }
.explore-panel.start .primary-board-action { width:100%; }
.explore-panel.alert { flex-direction:column; align-items:stretch; gap:.5rem; padding:.5rem; white-space:normal; }
.panel-label,.panel-status { display:inline-flex; align-items:center; gap:.32rem; }
.explore-panel.alert .panel-status { width:100%; max-width:none; min-height:30px; overflow:visible; justify-content:center; font-size:.74rem; text-align:center; text-overflow:clip; }
.panel-label svg,.panel-status svg { width:15px; height:15px; flex:0 0 auto; }
.row-buttons { margin-inline-start:auto; }
.explore-panel.alert .row-buttons { width:100%; display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.45rem; margin:0; }
.explore-panel.alert .row-buttons > :only-child { grid-column:1 / -1; }
.btn-amber,.btn-outline { display:inline-flex; align-items:center; justify-content:center; gap:.28rem; border-radius:6px; }
.explore-panel.alert .btn-amber,.explore-panel.alert .btn-outline { width:100%; min-height:36px; padding:.42rem .5rem; font-size:.76rem; line-height:1.35; white-space:normal; }
.btn-amber svg,.btn-outline svg { width:14px; height:14px; }
.action-error { width:100%; padding:.34rem .5rem; border:1px solid rgba(209,119,110,.28); border-radius:6px; background:rgba(209,119,110,.05); color:#d9837a; white-space:normal; }
</style>
