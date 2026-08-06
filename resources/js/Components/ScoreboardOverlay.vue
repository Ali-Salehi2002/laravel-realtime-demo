<script setup>
import { computed } from 'vue';
import { Icon } from '@iconify/vue';

const props = defineProps({
  finalScores: { type: Object, required: true },
  winnerSeat: { type: [Number, String], required: true },
  seatNames: { type: Object, default: () => ({}) },
});

const rows = computed(() =>
  Object.entries(props.finalScores)
    .map(([seatIndex, s]) => ({ seatIndex: Number(seatIndex), ...s }))
    .sort((a, b) => b.total - a.total)
);

function seatLabel(seatIndex) {
  return props.seatNames?.[seatIndex] || `بازیکن ${seatIndex + 1}`;
}
</script>

<template>
  <div class="overlay-backdrop">
    <div class="overlay-panel">
      <p class="overlay-title"><Icon icon="mdi:trophy-variant-outline" /> پایان بازی</p>
      <p class="overlay-sub">اعماق فرمانروای خود را یافت</p>

      <table class="ledger">
        <thead>
          <tr>
            <th></th><th>بازیکن</th><th>لردها</th><th>هم‌پیمانان</th>
            <th>هیولاها</th><th>مناطق</th><th>مروارید</th><th>مجموع</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(row, i) in rows" :key="row.seatIndex" :class="{ winner: row.seatIndex === Number(winnerSeat) }">
            <td class="rank">{{ i + 1 }}</td>
            <td class="name">{{ seatLabel(row.seatIndex) }}</td>
            <td>{{ row.lords }}</td>
            <td>{{ row.allies }}</td>
            <td>{{ row.monster_tokens }}</td>
            <td>{{ row.locations }}</td>
            <td>{{ row.pearls }}</td>
            <td class="total">{{ row.total }}</td>
          </tr>
        </tbody>
      </table>

      <p class="winner-note"><Icon icon="mdi:crown" /> {{ seatLabel(winnerSeat) }} برنده شد</p>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position:fixed; inset:0; padding:clamp(14px,3vw,36px); background:rgba(0,7,11,.88); backdrop-filter:blur(12px); display:flex; align-items:center; justify-content:center; z-index:100; }
.overlay-panel { position:relative; overflow:auto; background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); border:1px solid rgba(77,229,208,.5); border-radius:14px; padding:clamp(1.3rem,3vw,2.5rem); width:min(94vw,780px); font-family:var(--font-fa); text-align:center; box-shadow:0 30px 90px rgba(0,0,0,.68); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.overlay-title { display:flex; align-items:center; justify-content:center; gap:.5rem; font-family:var(--font-display); font-size:1.6rem; color:var(--color-pearl); margin-bottom:.3rem; }
.overlay-title svg { color:var(--color-amber); }
.overlay-sub { color: var(--color-pearl-dim); font-size: 0.9rem; margin-bottom: 1.5rem; }
.ledger { width:100%; overflow:hidden; border:1px solid rgba(70,128,132,.28); border-radius:9px; border-collapse:separate; border-spacing:0; background:rgba(1,9,13,.42); font-family:var(--font-mono); font-size:.85rem; }
.ledger th { color: var(--color-pearl-dim); font-family: var(--font-fa); font-weight: 400; font-size: 0.78rem; padding: 0.5rem; border-bottom: 1px solid var(--color-current); }
.ledger td { padding: 0.6rem 0.5rem; color: var(--color-pearl); border-bottom: 1px solid rgba(30, 58, 82, 0.4); }
.ledger td.name { font-family: var(--font-fa); text-align: right; }
.ledger td.rank { color: var(--color-pearl-dim); }
.ledger td.total { color: var(--color-teal); font-weight: 600; }
.ledger tr.winner td { color: var(--color-amber); }
.ledger tr.winner td.total { color: var(--color-amber); text-shadow: 0 0 10px rgba(255, 155, 74, 0.6); }
.winner-note { display:flex; align-items:center; justify-content:center; gap:.4rem; margin-top:1.5rem; font-size:1.1rem; color:var(--color-amber); }
</style>
