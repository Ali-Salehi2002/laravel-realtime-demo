<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Icon } from '@iconify/vue';

const props = defineProps({
  finalScores: { type: Object, required: true },
  winnerSeat: { type: [Number, String], required: true },
  seatNames: { type: Object, default: () => ({}) },
  roomCode: { type: String, required: true },
  mySeat: { type: Object, default: null },
  canUndo: { type: Boolean, default: false },
  undoStepsAvailable: { type: Number, default: 0 },
});

const emit = defineEmits(['undo']);

const expandedSeat = ref(null);
const restartBusy = ref(false);
const restartError = ref('');

const rows = computed(() =>
  Object.entries(props.finalScores)
    .map(([seatIndex, score]) => ({ seatIndex: Number(seatIndex), ...score }))
    .sort((a, b) => b.total - a.total)
);

const raceLabels = {
  octopus: 'اختاپوس',
  crab: 'خرچنگ',
  seahorse: 'اسب دریایی',
  jellyfish: 'عروس دریایی',
  nautilus: 'صدف‌پوش',
};

const statusLabels = {
  free: 'آزاد',
  covered: 'پوشیده',
  disabled: 'از کار افتاده',
};

function seatLabel(seatIndex) {
  return props.seatNames?.[seatIndex] || `بازیکن ${seatIndex + 1}`;
}

function toggleRow(seatIndex) {
  expandedSeat.value = expandedSeat.value === seatIndex ? null : seatIndex;
}

function restartGame() {
  if (restartBusy.value || !props.mySeat) return;

  restartError.value = '';
  router.post(`/rooms/${props.roomCode}/restart`, {
    seat_index: props.mySeat.seatIndex,
    rejoin_token: props.mySeat.token,
  }, {
    onStart: () => { restartBusy.value = true; },
    onError: (errors) => { restartError.value = errors.restart || 'شروع دوبارهٔ بازی ناموفق بود.'; },
    onFinish: () => { restartBusy.value = false; },
  });
}
</script>

<template>
  <div class="overlay-backdrop" dir="rtl">
    <div class="overlay-panel">
      <p class="overlay-title"><Icon icon="mdi:trophy-variant-outline" /> پایان بازی</p>
      <p class="overlay-sub">برای دیدن جزئیات امتیاز، ردیف هر بازیکن را انتخاب کنید.</p>

      <div class="table-scroll">
        <table class="ledger">
          <thead>
            <tr>
              <th aria-label="رتبه"></th>
              <th>بازیکن</th>
              <th>لردها</th>
              <th>هم‌پیمانان</th>
              <th>هیولاها</th>
              <th>مناطق</th>
              <th>مروارید</th>
              <th>مجموع</th>
            </tr>
          </thead>
          <tbody>
            <template v-for="(row, index) in rows" :key="row.seatIndex">
              <tr
                class="score-row"
                :class="{
                  winner: row.seatIndex === Number(winnerSeat),
                  expanded: expandedSeat === row.seatIndex,
                }"
                tabindex="0"
                role="button"
                :aria-expanded="expandedSeat === row.seatIndex"
                :aria-controls="`score-details-${row.seatIndex}`"
                @click="toggleRow(row.seatIndex)"
                @keydown.enter.prevent="toggleRow(row.seatIndex)"
                @keydown.space.prevent="toggleRow(row.seatIndex)"
              >
                <td class="rank">
                  <Icon class="row-chevron" icon="mdi:chevron-left" aria-hidden="true" />
                  <span>{{ index + 1 }}</span>
                </td>
                <td class="name">
                  <Icon v-if="row.seatIndex === Number(winnerSeat)" icon="mdi:crown" aria-label="برنده" />
                  {{ seatLabel(row.seatIndex) }}
                </td>
                <td>{{ row.lords }}</td>
                <td>{{ row.allies }}</td>
                <td>{{ row.monster_tokens }}</td>
                <td>{{ row.locations }}</td>
                <td>{{ row.pearls }}</td>
                <td class="total">{{ row.total }}</td>
              </tr>

              <tr
                v-if="expandedSeat === row.seatIndex"
                :id="`score-details-${row.seatIndex}`"
                class="details-row"
              >
                <td colspan="8">
                  <div v-if="row.breakdown" class="score-details">
                    <section class="detail-card">
                      <h3><Icon icon="game-icons:hooded-assassin" /> لردها <b>{{ row.lords }}</b></h3>
                      <ul v-if="row.breakdown.lords?.length">
                        <li v-for="lord in row.breakdown.lords" :key="`${lord.slug}-${lord.status}`">
                          <span>{{ lord.name_fa }}</span>
                          <small v-if="lord.status && lord.status !== 'free'">{{ statusLabels[lord.status] || lord.status }}</small>
                          <strong>{{ lord.points }}+</strong>
                        </li>
                      </ul>
                      <p v-else class="empty-detail">بدون لرد امتیازآور</p>
                    </section>

                    <section class="detail-card">
                      <h3><Icon icon="mdi:cards-playing-outline" /> هم‌پیمانان <b>{{ row.allies }}</b></h3>
                      <ul v-if="row.breakdown.allies?.length">
                        <li v-for="ally in row.breakdown.allies" :key="ally.race">
                          <span>{{ raceLabels[ally.race] || ally.race }}</span>
                          <small>کارت‌ها: {{ ally.values.join('، ') }}</small>
                          <strong>{{ ally.points }}+</strong>
                        </li>
                      </ul>
                      <p v-else class="empty-detail">بدون هم‌پیمان امتیازآور</p>
                      <p v-if="row.breakdown.allies?.length" class="rule-note">از هر نژاد فقط بالاترین کارت حساب شده است.</p>
                    </section>

                    <section class="detail-card">
                      <h3><Icon icon="game-icons:sea-creature" /> غنیمت هیولا <b>{{ row.monster_tokens }}</b></h3>
                      <div v-if="row.breakdown.monster_tokens?.length" class="token-list">
                        <span v-for="(token, tokenIndex) in row.breakdown.monster_tokens" :key="tokenIndex">{{ token }}</span>
                      </div>
                      <p v-else class="empty-detail">بدون ژتون هیولا</p>
                    </section>

                    <section class="detail-card">
                      <h3><Icon icon="mdi:map-marker-radius-outline" /> مناطق <b>{{ row.locations }}</b></h3>
                      <ul v-if="row.breakdown.locations?.length">
                        <li v-for="location in row.breakdown.locations" :key="location.slug">
                          <span>{{ location.name_fa }}</span>
                          <strong>{{ location.points }}+</strong>
                        </li>
                      </ul>
                      <p v-else class="empty-detail">بدون منطقهٔ کنترل‌شده</p>
                    </section>

                    <div class="tie-breakers">
                      <span><Icon icon="game-icons:pearl-necklace" /> مروارید برای شکستن تساوی: <b>{{ row.pearls }}</b></span>
                    </div>
                  </div>

                  <div v-else class="legacy-details">
                    جزئیات ریز برای این نتیجهٔ قدیمی ذخیره نشده است؛ جمع هر بخش در ردیف بالا نمایش داده می‌شود.
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <p class="winner-note"><Icon icon="mdi:crown" /> {{ seatLabel(winnerSeat) }} برنده شد</p>
      <p v-if="restartError" class="restart-error">{{ restartError }}</p>

      <div class="score-actions">
        <button v-if="canUndo" class="score-action secondary" type="button" @click="emit('undo')">
          <Icon icon="mdi:undo-variant" />
          بازگشت یک حرکت
          <b v-if="undoStepsAvailable">{{ undoStepsAvailable }}</b>
        </button>
        <Link class="score-action secondary" href="/">
          <Icon icon="mdi:home-outline" />
          رفتن به خانه
        </Link>
        <button v-if="mySeat" class="score-action primary" type="button" :disabled="restartBusy" @click="restartGame">
          <Icon :icon="restartBusy ? 'mdi:loading' : 'mdi:restart'" :class="{ spinning: restartBusy }" />
          {{ restartBusy ? 'در حال شروع بازی…' : 'بازی دوباره' }}
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.overlay-backdrop { position:fixed; inset:0; padding:clamp(10px,3vw,36px); background:rgba(0,7,11,.9); backdrop-filter:blur(12px); display:flex; align-items:center; justify-content:center; z-index:100; }
.overlay-panel { position:relative; overflow:auto; max-height:calc(100dvh - 20px); background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 32%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); border:1px solid rgba(77,229,208,.5); border-radius:14px; padding:clamp(1rem,3vw,2.5rem); width:min(96vw,960px); font-family:var(--font-fa); text-align:center; box-shadow:0 30px 90px rgba(0,0,0,.68); }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:24%; left:24%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.overlay-title { display:flex; align-items:center; justify-content:center; gap:.5rem; margin:0 0 .3rem; font-family:var(--font-display); font-size:1.6rem; color:var(--color-pearl); }
.overlay-title svg { color:var(--color-amber); }
.overlay-sub { margin:0 0 1.25rem; color:var(--color-pearl-dim); font-size:.86rem; }
.table-scroll { overflow-x:auto; border:1px solid rgba(70,128,132,.28); border-radius:9px; background:rgba(1,9,13,.42); }
.ledger { width:100%; min-width:680px; border-collapse:separate; border-spacing:0; font-family:var(--font-mono); font-size:.85rem; }
.ledger th { padding:.58rem .5rem; border-bottom:1px solid var(--color-current); color:var(--color-pearl-dim); font-family:var(--font-fa); font-size:.76rem; font-weight:400; white-space:nowrap; }
.ledger td { padding:.65rem .5rem; border-bottom:1px solid rgba(30,58,82,.4); color:var(--color-pearl); }
.score-row { cursor:pointer; transition:background .18s ease; }
.score-row:hover,.score-row:focus-visible { outline:0; background:rgba(77,229,208,.07); }
.score-row.expanded { background:rgba(77,229,208,.055); }
.ledger td.name { font-family:var(--font-fa); text-align:right; white-space:nowrap; }
.name svg { width:15px; vertical-align:-2px; color:var(--color-amber); }
.ledger td.rank { display:flex; align-items:center; justify-content:center; gap:.15rem; color:var(--color-pearl-dim); }
.row-chevron { width:16px; transition:transform .18s ease; }
.score-row.expanded .row-chevron { transform:rotate(-90deg); }
.ledger td.total { color:var(--color-teal); font-weight:700; }
.ledger tr.winner > td { color:var(--color-amber); }
.ledger tr.winner td.total { color:var(--color-amber); text-shadow:0 0 10px rgba(255,155,74,.6); }
.details-row > td { padding:0; background:rgba(0,7,11,.48); font-family:var(--font-fa); }
.score-details { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:.65rem; padding:.8rem; text-align:right; }
.detail-card { min-width:0; padding:.72rem .8rem; border:1px solid rgba(70,128,132,.23); border-radius:8px; background:rgba(7,25,32,.58); }
.detail-card h3 { display:flex; align-items:center; gap:.38rem; margin:0 0 .55rem; color:var(--color-pearl); font-size:.78rem; font-weight:600; }
.detail-card h3 svg { width:17px; color:var(--color-teal); }
.detail-card h3 b { margin-right:auto; color:var(--color-teal); font-family:var(--font-mono); }
.detail-card ul { display:grid; gap:.34rem; margin:0; padding:0; list-style:none; }
.detail-card li { display:flex; align-items:center; gap:.45rem; min-width:0; color:#c7d6d3; font-size:.72rem; }
.detail-card li span { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
.detail-card li small { color:#6f9193; font-size:.62rem; white-space:nowrap; }
.detail-card li strong { margin-right:auto; color:var(--color-amber); font-family:var(--font-mono); font-size:.72rem; }
.empty-detail,.rule-note { margin:.15rem 0 0; color:#66868a; font-size:.68rem; }
.rule-note { margin-top:.55rem; padding-top:.45rem; border-top:1px solid rgba(70,128,132,.15); }
.token-list { display:flex; flex-wrap:wrap; gap:.4rem; }
.token-list span { display:grid; place-items:center; width:29px; height:29px; border:1px solid rgba(218,166,76,.55); border-radius:50%; color:var(--color-amber); background:rgba(218,166,76,.08); font-family:var(--font-mono); font-weight:700; }
.tie-breakers { grid-column:1/-1; display:flex; flex-wrap:wrap; justify-content:center; gap:.7rem 1.5rem; padding:.65rem .8rem; border:1px dashed rgba(218,166,76,.27); border-radius:8px; color:#94aaa9; font-size:.7rem; }
.tie-breakers span { display:flex; align-items:center; gap:.35rem; }
.tie-breakers svg,.tie-breakers b { color:var(--color-amber); }
.legacy-details { padding:1rem; color:#789497; font-family:var(--font-fa); font-size:.75rem; }
.winner-note { display:flex; align-items:center; justify-content:center; gap:.4rem; margin:1.25rem 0 0; font-size:1.05rem; color:var(--color-amber); }
.restart-error { margin:.65rem 0 0; color:#d9837a; font-size:.75rem; }
.score-actions { display:flex; justify-content:center; gap:.7rem; margin-top:1rem; }
.score-action { min-width:145px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; gap:.45rem; padding:.65rem 1rem; border-radius:8px; font-family:var(--font-fa); font-size:.78rem; font-weight:600; text-decoration:none; cursor:pointer; transition:transform .18s ease,filter .18s ease; }
.score-action:hover { transform:translateY(-1px); filter:brightness(1.08); }
.score-action:focus-visible { outline:2px solid var(--color-teal); outline-offset:3px; }
.score-action.primary { border:1px solid #e9c66c; color:#1d170b; background:linear-gradient(135deg,#f0cf79,#b97b2f); }
.score-action.secondary { border:1px solid rgba(77,229,208,.5); color:var(--color-teal); background:rgba(77,229,208,.06); }
.score-action:disabled { opacity:.55; cursor:wait; transform:none; }
.spinning { animation:spin .8s linear infinite; }
@keyframes spin { to { transform:rotate(360deg); } }
@media (max-width:700px) {
  .overlay-backdrop { align-items:flex-start; padding:8px; }
  .overlay-panel { width:100%; max-height:calc(100dvh - 16px); padding:1rem .65rem; }
  .overlay-title { font-size:1.35rem; }
  .overlay-sub { font-size:.74rem; }
  .score-details { grid-template-columns:1fr; }
  .tie-breakers { grid-column:auto; align-items:flex-start; flex-direction:column; }
  .score-actions { flex-direction:column-reverse; }
  .score-action { width:100%; }
}
@media (prefers-reduced-motion:reduce) {
  .score-row,.row-chevron,.score-action { transition:none; }
  .spinning { animation:none; }
}
</style>
