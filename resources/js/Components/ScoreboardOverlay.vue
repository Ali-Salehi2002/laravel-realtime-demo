<script setup>
import { computed } from 'vue';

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
      <p class="overlay-title">پایان بازی</p>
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

      <p class="winner-note">🏆 {{ seatLabel(winnerSeat) }} برنده شد</p>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position: fixed; inset: 0; background: rgba(5, 10, 15, 0.9); display: flex; align-items: center; justify-content: center; z-index: 100; }
.overlay-panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 2.5rem; width: min(94vw, 720px); font-family: var(--font-fa); text-align: center; }
.overlay-title { font-family: var(--font-display); font-size: 1.6rem; color: var(--color-pearl); margin-bottom: 0.3rem; }
.overlay-sub { color: var(--color-pearl-dim); font-size: 0.9rem; margin-bottom: 1.5rem; }
.ledger { width: 100%; border-collapse: collapse; font-family: var(--font-mono); font-size: 0.85rem; }
.ledger th { color: var(--color-pearl-dim); font-family: var(--font-fa); font-weight: 400; font-size: 0.78rem; padding: 0.5rem; border-bottom: 1px solid var(--color-current); }
.ledger td { padding: 0.6rem 0.5rem; color: var(--color-pearl); border-bottom: 1px solid rgba(30, 58, 82, 0.4); }
.ledger td.name { font-family: var(--font-fa); text-align: right; }
.ledger td.rank { color: var(--color-pearl-dim); }
.ledger td.total { color: var(--color-teal); font-weight: 600; }
.ledger tr.winner td { color: var(--color-amber); }
.ledger tr.winner td.total { color: var(--color-amber); text-shadow: 0 0 10px rgba(255, 155, 74, 0.6); }
.winner-note { margin-top: 1.5rem; font-size: 1.1rem; color: var(--color-amber); }
</style>