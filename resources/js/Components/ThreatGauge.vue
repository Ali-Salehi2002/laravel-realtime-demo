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
    <div
      v-for="n in 6"
      :key="n"
      class="space-row"
      :class="{ active: n === position, 'multi-reward': n === 2 || n === 5 }"
    >
      <span class="reward-options">
        <template v-for="(option, optionIndex) in REWARDS[n]" :key="`${n}-${optionIndex}`">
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
.gauge {
  width:100%; height:100%; min-height:0;
  display:grid; grid-template-columns:repeat(6,minmax(0,1fr)); align-items:stretch; gap:2px;
  overflow:hidden; padding:1px;
  direction:rtl;
}
.space-row {
  width:auto; min-width:0; min-height:0;
  display:flex; align-items:stretch; justify-content:center;
  border:1px solid rgba(57,106,112,.34); border-radius:5px;
  padding:1px; background:rgba(1,10,14,.42); color:var(--color-pearl-dim);
}
.space-row.active { border-color:var(--color-amber); color:var(--color-amber); background:linear-gradient(90deg,rgba(217,168,78,.12),rgba(217,168,78,.04)); box-shadow:0 0 12px rgba(217,168,78,.18); }
.reward-options { min-height:0; width:100%; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:2px; direction:rtl; }
.reward-option { max-width:100%; min-height:0; display:inline-flex; align-items:center; justify-content:center; gap:1px; padding:1px; border:1px solid rgba(82,127,131,.27); border-radius:999px; background:rgba(2,13,18,.72); }
.multi-reward .reward-options { justify-content:center; gap:4px; }
.multi-reward .reward-option { gap:5px; padding-inline:2px; }
.multi-reward .reward-option svg { width:12px; height:12px; }
.multi-reward .reward-pearl { width:12px; height:12px; }
.active .reward-option { border-color:rgba(217,168,78,.35); background:rgba(217,168,78,.055); }
.reward-option svg { width:clamp(12px,.78vw,15px); height:clamp(12px,.78vw,15px); flex:0 0 auto; }
.reward-pearl { width:clamp(11px,.72vw,14px); height:clamp(11px,.72vw,14px); flex:0 0 auto; display:inline-block; border:1px solid #d9d9cf; border-radius:50%; background:radial-gradient(circle at 35% 30%,#fff,#7f9ca1 70%); box-shadow:0 0 5px rgba(230,244,241,.2); }
.reward-key { color:var(--color-amber-bright); }
.reward-token { color:#c08270; filter:drop-shadow(0 0 3px rgba(192,130,112,.28)); }

@media (max-height:820px), (max-width:1050px) {
  .multi-reward .reward-options { gap:3px; }
  .multi-reward .reward-option { gap:4px; padding:0 1px; }
  .multi-reward .reward-option svg,
  .multi-reward .reward-pearl { width:10px; height:10px; }
}
</style>
