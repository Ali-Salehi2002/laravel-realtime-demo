<!-- resources/js/Components/ThreatGauge.vue -->
<script setup>
import { Icon } from '@iconify/vue';

defineProps({ position: { type: Number, required: true } });

const REWARDS = {
  1: [['pearl'], ['token']],
  2: [['pearl', 'pearl'], ['pearl', 'token'], ['token', 'token']],
  3: [['key']],
  4: [['key', 'pearl'], ['key', 'token']],
  5: [
    ['key', 'pearl', 'pearl'],
    ['key', 'pearl', 'token'],
    ['key', 'token', 'token'],
  ],
  6: [['key', 'key']],
};

const LABELS = {
  pearl: 'مروارید',
  token: 'نشان هیولا',
  key: 'کلید',
};

function optionLabel(option) {
  return option.map((reward) => LABELS[reward]).join(' و ');
}
</script>

<template>
  <div class="gauge">
    <div v-for="n in 6" :key="n" class="space-row" :class="{ active: n === position }">
      <span class="space-num"><i />{{ n }}</span>
      <span class="reward-options">
        <template v-for="(option, optionIndex) in REWARDS[n]" :key="`${n}-${optionIndex}`">
          <small v-if="optionIndex" class="or-txt">یا</small>
          <span class="reward-option" :title="optionLabel(option)" :aria-label="optionLabel(option)">
            <template v-for="(reward, rewardIndex) in option" :key="`${reward}-${rewardIndex}`">
              <i v-if="reward === 'pearl'" class="reward-pearl" aria-hidden="true" />
              <Icon v-else-if="reward === 'key'" class="reward-key" icon="mdi:key" aria-hidden="true" />
              <Icon v-else class="reward-token" icon="mdi:hexagon-slice-6" aria-hidden="true" />
            </template>
          </span>
        </template>
      </span>
    </div>
  </div>
</template>

<style scoped>
.gauge { height:100%; display:flex; flex-direction:column; justify-content:center; gap:.3rem; }
.space-row {
  min-height:31px; display:flex; align-items:center; gap:.38rem;
  border:1px solid rgba(57,106,112,.34); border-radius:6px;
  padding:.25rem .38rem; background:rgba(1,10,14,.42); color:var(--color-pearl-dim);
}
.space-row.active { border-color:var(--color-amber); color:var(--color-amber); background:linear-gradient(90deg,rgba(217,168,78,.12),rgba(217,168,78,.04)); box-shadow:0 0 12px rgba(217,168,78,.18); }
.space-num { width:22px; flex-shrink:0; display:flex; align-items:center; gap:4px; font-family:var(--font-mono); font-size:.72rem; }
.space-num i { width:4px; height:4px; border-radius:50%; background:currentColor; opacity:.38; }
.active .space-num i { opacity:1; box-shadow:0 0 7px currentColor; }
.reward-options { flex:1; display:flex; align-items:center; justify-content:center; gap:3px; flex-wrap:wrap; direction:rtl; }
.reward-option { min-height:21px; display:inline-flex; align-items:center; justify-content:center; gap:3px; padding:3px 5px; border:1px solid rgba(82,127,131,.27); border-radius:999px; background:rgba(2,13,18,.72); }
.active .reward-option { border-color:rgba(217,168,78,.35); background:rgba(217,168,78,.055); }
.reward-option svg { width:12px; height:12px; flex:0 0 auto; }
.reward-pearl { width:11px; height:11px; flex:0 0 auto; display:inline-block; border:1px solid #d9d9cf; border-radius:50%; background:radial-gradient(circle at 35% 30%,#fff,#7f9ca1 70%); box-shadow:0 0 5px rgba(230,244,241,.2); }
.reward-key { color:var(--color-amber-bright); }
.reward-token { color:#c08270; filter:drop-shadow(0 0 3px rgba(192,130,112,.28)); }
.or-txt { color:#607e82; font-family:var(--font-fa); font-size:.54rem; }
</style>
