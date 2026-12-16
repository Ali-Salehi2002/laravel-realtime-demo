<script setup>
import { computed, ref } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { Icon } from '@iconify/vue';
import PostGameChronicle from './PostGameChronicle.vue';

const props = defineProps({
  finalScores: { type: Object, required: true },
  winnerSeat: { type: [Number, String], required: true },
  seatNames: { type: Object, default: () => ({}) },
  roomCode: { type: String, required: true },
  mySeat: { type: Object, default: null },
});

const expandedSeat = ref(null);
const activeView = ref('scores');
const restartBusy = ref(false);
const restartError = ref('');

const rows = computed(() =>
  Object.entries(props.finalScores)
    .map(([seatIndex, score]) => ({ seatIndex: Number(seatIndex), ...score }))
    .sort((a, b) => (
      Number(b.total ?? 0) - Number(a.total ?? 0)
      || Number(b.pearls ?? 0) - Number(a.pearls ?? 0)
      || Number(b.highest_single_lord ?? 0) - Number(a.highest_single_lord ?? 0)
    ))
);

const winnerRow = computed(() => rows.value.find(
  (row) => row.seatIndex === Number(props.winnerSeat),
) ?? rows.value[0]);

const scoreCategories = [
  { key: 'lords', label: 'لردها', icon: 'mdi:crown-outline', tone: 'lords' },
  { key: 'allies', label: 'هم‌پیمانان', icon: 'mdi:cards-playing-outline', tone: 'allies' },
  { key: 'monster_tokens', label: 'هیولاها', icon: 'game-icons:fish-monster', tone: 'monsters' },
  { key: 'locations', label: 'مناطق', icon: 'mdi:map-marker-radius-outline', tone: 'locations' },
];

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

const guildLabels = {
  ambassador: 'سفیران',
  politician: 'سیاستمداران',
  military: 'نظامیان',
  farmer: 'کشاورزان',
  mage: 'ساحران',
  merchant: 'بازرگانان',
};

function seatLabel(seatIndex) {
  return props.seatNames?.[seatIndex] || `بازیکن ${seatIndex + 1}`;
}

function toggleRow(seatIndex) {
  expandedSeat.value = expandedSeat.value === seatIndex ? null : seatIndex;
}

function scoreShare(row, key) {
  const total = Number(row.total ?? 0);
  const score = Math.max(0, Number(row[key] ?? 0));
  return total > 0 ? `${(score / total) * 100}%` : '0%';
}

function scoreValue(value) {
  return Number(value ?? 0).toLocaleString('fa-IR');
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
      <header class="score-hero">
        <div class="title-block">
          <span class="trophy-mark" aria-hidden="true">
            <Icon icon="mdi:chart-box-outline" />
          </span>
          <div>
            <p class="score-eyebrow">نتیجه</p>
            <h1>پایان بازی</h1>
          </div>
        </div>

        <div v-if="winnerRow" class="winner-summary">
          <span class="winner-crown"><Icon icon="mdi:crown-outline" /></span>
          <span class="winner-copy">
            <strong>{{ seatLabel(winnerRow.seatIndex) }}</strong>
          </span>
          <span class="winner-score">
            <b>{{ scoreValue(winnerRow.total) }} <small>امتیاز</small></b>
          </span>
        </div>
      </header>

      <nav class="result-tabs" role="tablist" aria-label="نمایش نتیجهٔ بازی">
        <button
          id="chronicle-tab"
          type="button"
          role="tab"
          :aria-selected="activeView === 'chronicle'"
          aria-controls="chronicle-panel"
          :class="{ selected: activeView === 'chronicle' }"
          @click="activeView = 'chronicle'"
        >
          <Icon icon="mdi:view-dashboard-outline" />
          خلاصه
        </button>
        <button
          id="scores-tab"
          type="button"
          role="tab"
          :aria-selected="activeView === 'scores'"
          aria-controls="scores-panel"
          :class="{ selected: activeView === 'scores' }"
          @click="activeView = 'scores'"
        >
          <Icon icon="mdi:podium" />
          امتیازات
        </button>
      </nav>

      <PostGameChronicle
        v-if="activeView === 'chronicle'"
        id="chronicle-panel"
        role="tabpanel"
        aria-labelledby="chronicle-tab"
        :final-scores="finalScores"
        :winner-seat="winnerSeat"
        :seat-names="seatNames"
      />

      <div
        v-else
        id="scores-panel"
        class="table-scroll"
        role="tabpanel"
        aria-labelledby="scores-tab"
      >
        <table class="ledger">
          <colgroup>
            <col class="rank-column">
            <col class="player-column">
            <col v-for="category in scoreCategories" :key="category.key" class="category-column">
            <col class="tie-column">
            <col class="total-column">
            <col class="control-column">
          </colgroup>
          <thead>
            <tr>
              <th>رتبه</th>
              <th>بازیکن</th>
              <th v-for="category in scoreCategories" :key="category.key">
                <span class="heading-label">
                  <Icon :icon="category.icon" />
                  {{ category.label }}
                </span>
              </th>
              <th>
                <span class="heading-label tie-heading">
                  <Icon icon="game-icons:pearl-necklace" />
                  تساوی‌شکن
                </span>
              </th>
              <th>مجموع</th>
              <th aria-label="نمایش جزئیات"></th>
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
                  <span class="rank-medal" :class="`rank-${index + 1}`">{{ scoreValue(index + 1) }}</span>
                </td>
                <td class="name">
                  <span class="player-name">
                    <Icon v-if="row.seatIndex === Number(winnerSeat)" icon="mdi:crown" aria-label="برنده" />
                    {{ seatLabel(row.seatIndex) }}
                  </span>
                  <small v-if="row.seatIndex === Number(winnerSeat)">برنده</small>
                </td>
                <td
                  v-for="category in scoreCategories"
                  :key="category.key"
                  class="category-score"
                  :class="category.tone"
                >
                  <span><Icon :icon="category.icon" /> {{ scoreValue(row[category.key]) }}</span>
                </td>
                <td class="tie-value">
                  <span><Icon icon="game-icons:pearl-necklace" /> {{ scoreValue(row.pearls) }}</span>
                </td>
                <td class="total">
                  <strong>{{ scoreValue(row.total) }}</strong>
                  <small>امتیاز</small>
                </td>
                <td class="details-control">
                  <button
                    type="button"
                    :aria-label="expandedSeat === row.seatIndex ? 'بستن جزئیات امتیاز' : 'نمایش جزئیات امتیاز'"
                    :aria-expanded="expandedSeat === row.seatIndex"
                    :aria-controls="`score-details-${row.seatIndex}`"
                    @click.stop="toggleRow(row.seatIndex)"
                  >
                    <span>{{ expandedSeat === row.seatIndex ? 'بستن' : 'جزئیات' }}</span>
                    <Icon class="row-chevron" icon="mdi:chevron-down" aria-hidden="true" />
                  </button>
                </td>
              </tr>

              <tr
                v-if="expandedSeat === row.seatIndex"
                :id="`score-details-${row.seatIndex}`"
                class="details-row"
              >
                <td colspan="9">
                  <div v-if="row.breakdown" class="score-details">
                    <section class="score-composition">
                      <div class="composition-heading">
                        <span>
                          <Icon icon="mdi:chart-donut" />
                          ترکیب امتیاز {{ seatLabel(row.seatIndex) }}
                        </span>
                        <strong>{{ scoreValue(row.total) }} امتیاز</strong>
                      </div>
                      <div class="score-bar" aria-hidden="true">
                        <span
                          v-for="category in scoreCategories"
                          :key="category.key"
                          class="score-bar-segment"
                          :class="category.tone"
                          :style="{ '--share': scoreShare(row, category.key) }"
                        ></span>
                      </div>
                      <div class="composition-legend">
                        <span v-for="category in scoreCategories" :key="category.key" :class="category.tone">
                          <i></i>{{ category.label }} <b>{{ scoreValue(row[category.key]) }}</b>
                        </span>
                      </div>
                    </section>

                    <section class="detail-card">
                      <h3><Icon icon="mdi:crown-outline" /> لردها <b>{{ scoreValue(row.lords) }}</b></h3>
                      <ul v-if="row.breakdown.lords?.length">
                        <li v-for="lord in row.breakdown.lords" :key="`${lord.slug}-${lord.status}`">
                          <span class="item-copy">
                            <b>{{ lord.name_fa }}</b>
                            <small>
                              {{ guildLabels[lord.guild] || lord.guild || 'بدون صنف' }}
                              <template v-if="lord.status && lord.status !== 'free'">
                                · {{ statusLabels[lord.status] || lord.status }}
                              </template>
                            </small>
                          </span>
                          <strong>+{{ scoreValue(lord.points) }}</strong>
                        </li>
                      </ul>
                      <p v-else class="empty-detail">بدون لرد امتیازآور</p>
                    </section>

                    <section class="detail-card ally-detail-card">
                      <h3><Icon icon="mdi:cards-playing-outline" /> هم‌پیمانان <b>{{ scoreValue(row.allies) }}</b></h3>
                      <ul v-if="row.breakdown.allies?.length">
                        <li v-for="ally in row.breakdown.allies" :key="ally.race">
                          <span class="item-copy">
                            <b>{{ raceLabels[ally.race] || ally.race }}</b>
                            <small>{{ scoreValue(ally.card_count ?? ally.values.length) }} کارت</small>
                          </span>
                          <span class="ally-values" aria-label="قدرت کارت‌ها">
                            <i
                              v-for="(value, valueIndex) in ally.values"
                              :key="`${ally.race}-${valueIndex}`"
                              :class="{ counted: valueIndex === 0 }"
                            >{{ scoreValue(value) }}</i>
                          </span>
                          <strong>+{{ scoreValue(ally.points) }}</strong>
                        </li>
                      </ul>
                      <p v-else class="empty-detail">بدون هم‌پیمان امتیازآور</p>
                      <p v-if="row.breakdown.allies?.length" class="rule-note">
                        عدد برجسته، بالاترین کارت هر نژاد و امتیاز محاسبه‌شده است.
                      </p>
                    </section>

                    <section class="detail-card">
                      <h3><Icon icon="game-icons:fish-monster" /> غنیمت هیولا <b>{{ scoreValue(row.monster_tokens) }}</b></h3>
                      <div v-if="row.breakdown.monster_tokens?.length" class="token-list">
                        <span v-for="(token, tokenIndex) in row.breakdown.monster_tokens" :key="tokenIndex">{{ scoreValue(token) }}</span>
                      </div>
                      <p v-else class="empty-detail">بدون ژتون هیولا</p>
                    </section>

                    <section class="detail-card">
                      <h3><Icon icon="mdi:map-marker-radius-outline" /> مناطق <b>{{ scoreValue(row.locations) }}</b></h3>
                      <ul v-if="row.breakdown.locations?.length">
                        <li v-for="location in row.breakdown.locations" :key="location.slug">
                          <span class="item-copy">
                            <b>{{ location.name_fa }}</b>
                            <small v-if="location.description_fa">{{ location.description_fa }}</small>
                            <small v-if="location.copied_location" class="copied-location">
                              کپی از {{ location.copied_location.name_fa }} · {{ seatLabel(location.copied_location.seat_index) }}
                            </small>
                            <small v-else-if="location.copied_location === null" class="copied-location">
                              منطقه‌ای برای کپی وجود نداشت
                            </small>
                          </span>
                          <strong>+{{ scoreValue(location.points) }}</strong>
                        </li>
                      </ul>
                      <p v-else class="empty-detail">بدون منطقهٔ کنترل‌شده</p>
                    </section>

                    <div class="tie-breakers">
                      <span class="tie-title"><Icon icon="mdi:scale-balance" /> ترتیب شکستن تساوی</span>
                      <span><i>۱</i> مروارید بیشتر <b>{{ scoreValue(row.tie_breakers?.pearls ?? row.pearls) }}</b></span>
                      <Icon class="tie-arrow" icon="mdi:chevron-left" />
                      <span><i>۲</i> قوی‌ترین لرد <b>{{ scoreValue(row.tie_breakers?.highest_single_lord ?? row.highest_single_lord) }}</b></span>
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

      <p v-if="restartError" class="restart-error">{{ restartError }}</p>

      <div class="score-actions">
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
.overlay-backdrop { position:fixed; inset:0; z-index:100; display:flex; align-items:center; justify-content:center; padding:clamp(10px,3vw,36px); background:radial-gradient(circle at 50% 0,rgba(28,91,95,.22),transparent 42%),rgba(0,7,11,.92); backdrop-filter:blur(14px); }
.overlay-panel { position:relative; overflow:auto; width:min(96vw,1120px); max-height:calc(100dvh - 20px); padding:clamp(1.15rem,3vw,2.25rem); border:1px solid rgba(77,229,208,.42); border-radius:18px; background:linear-gradient(145deg,rgba(255,255,255,.035),transparent 28%),linear-gradient(155deg,rgba(10,34,43,.99),rgba(2,11,16,.99)); box-shadow:0 30px 90px rgba(0,0,0,.72),inset 0 1px rgba(255,255,255,.035); font-family:var(--font-fa); text-align:center; overscroll-behavior:contain; }
.overlay-panel::before { content:""; position:absolute; top:-1px; right:18%; left:18%; height:1px; background:linear-gradient(90deg,transparent,var(--color-amber),transparent); }
.score-hero { display:flex; align-items:center; justify-content:space-between; gap:clamp(1.25rem,3vw,2.5rem); margin-bottom:1rem; text-align:right; }
.title-block { display:flex; flex:1 1 auto; align-items:center; gap:1rem; min-width:0; }
.title-block > div { min-width:0; }
.trophy-mark { display:grid; flex:0 0 auto; place-items:center; width:44px; height:44px; border:1px solid rgba(104,151,151,.3); border-radius:12px; color:#89aaa8; background:rgba(77,229,208,.035); }
.trophy-mark svg { width:23px; height:23px; }
.score-eyebrow { margin:0 0 .1rem; color:var(--color-teal); font-size:.68rem; letter-spacing:.12em; }
.title-block h1 { margin:0; color:var(--color-pearl); font-family:var(--font-display); font-size:clamp(1.35rem,3vw,1.85rem); font-weight:700; line-height:1.35; }
.winner-summary { display:grid; flex:0 0 auto; grid-template-columns:24px minmax(0,1fr) auto; align-items:center; gap:.55rem; min-width:210px; padding:.55rem .7rem; border:1px solid rgba(104,151,151,.28); border-radius:9px; background:rgba(7,27,34,.58); }
.winner-crown { display:grid; flex:0 0 auto; place-items:center; width:24px; height:24px; color:#bfa665; }
.winner-crown svg { width:17px; }
.winner-copy { display:grid; min-width:0; text-align:right; }
.winner-copy strong { overflow:hidden; color:#d9e5e2; font-size:.78rem; text-overflow:ellipsis; white-space:nowrap; }
.winner-score { display:grid; min-width:64px; padding-right:.65rem; border-right:1px solid rgba(104,151,151,.2); text-align:center; font-variant-numeric:tabular-nums; }
.winner-score b { color:#bba76f; font-family:var(--font-mono); font-size:.86rem; line-height:1.1; white-space:nowrap; }
.winner-score small { color:#778d8d; font-family:var(--font-fa); font-size:.55rem; font-weight:400; }
.result-tabs { width:fit-content; display:flex; gap:.3rem; margin:0 auto 1rem; padding:.28rem; border:1px solid rgba(70,128,132,.28); border-radius:10px; background:rgba(1,9,13,.52); }
.result-tabs button { min-height:35px; display:inline-flex; align-items:center; justify-content:center; gap:.38rem; padding:.42rem .8rem; border:1px solid transparent; border-radius:7px; color:#708d90; background:transparent; font-family:var(--font-fa); font-size:.68rem; cursor:pointer; }
.result-tabs button svg { width:15px; }
.result-tabs button:hover { color:#b8ceca; }
.result-tabs button.selected { border-color:rgba(77,229,208,.38); color:var(--color-teal); background:rgba(77,229,208,.08); box-shadow:inset 0 1px rgba(255,255,255,.035); }
.result-tabs button:focus-visible { outline:2px solid var(--color-teal); outline-offset:2px; }
.table-scroll { overflow-x:auto; border:1px solid rgba(70,128,132,.28); border-radius:12px; background:rgba(1,9,13,.46); scrollbar-color:rgba(77,229,208,.35) transparent; scrollbar-width:thin; }
.ledger { width:100%; min-width:920px; table-layout:fixed; border-collapse:separate; border-spacing:0; font-family:var(--font-mono); font-size:.82rem; font-variant-numeric:tabular-nums; }
.rank-column { width:64px; }
.player-column { width:172px; }
.category-column { width:94px; }
.tie-column { width:108px; }
.total-column { width:82px; }
.control-column { width:102px; }
.ledger th { padding:.8rem .65rem; border-bottom:1px solid rgba(77,229,208,.34); color:#779799; background:rgba(7,25,32,.72); font-family:var(--font-fa); font-size:.68rem; font-weight:500; line-height:1.35; text-align:center; vertical-align:middle; white-space:nowrap; }
.ledger th:nth-child(2) { padding-right:.8rem; text-align:right; }
.heading-label { display:inline-flex; align-items:center; justify-content:center; gap:.35rem; }
.heading-label svg { flex:0 0 auto; width:14px; color:#739b9b; }
.tie-heading svg { color:#b79c67; }
.ledger td { height:62px; padding:.78rem .65rem; border-bottom:1px solid rgba(30,58,82,.45); color:var(--color-pearl); text-align:center; vertical-align:middle; }
.score-row { cursor:pointer; transition:background .18s ease,box-shadow .18s ease; }
.score-row:hover,.score-row:focus-visible { outline:0; background:rgba(77,229,208,.065); box-shadow:inset 3px 0 rgba(77,229,208,.4); }
.score-row.expanded { background:rgba(77,229,208,.075); box-shadow:inset 3px 0 var(--color-teal); }
.ledger td.name { min-width:0; padding-right:.8rem; font-family:var(--font-fa); text-align:right; white-space:nowrap; }
.player-name { display:flex; align-items:center; gap:.35rem; font-weight:600; }
.player-name svg { flex:0 0 auto; width:15px; color:var(--color-amber); }
.name > small { display:block; margin:.12rem 1.35rem 0 0; color:#b99755; font-size:.58rem; }
.ledger td.rank { text-align:center; }
.rank-medal { display:inline-grid; place-items:center; width:28px; height:28px; border:1px solid rgba(111,145,147,.32); border-radius:9px; color:#83a0a1; background:rgba(255,255,255,.025); font-size:.7rem; }
.rank-medal.rank-1 { border-color:rgba(218,166,76,.62); color:#1b1308; background:linear-gradient(145deg,#f0cf79,#ad732a); box-shadow:0 0 16px rgba(218,166,76,.18); }
.rank-medal.rank-2 { border-color:rgba(189,208,209,.48); color:#142024; background:linear-gradient(145deg,#d9e5e4,#7e9697); }
.rank-medal.rank-3 { border-color:rgba(181,118,75,.5); color:#21130d; background:linear-gradient(145deg,#ce986e,#81543b); }
.category-score span,.tie-value span { display:inline-flex; width:100%; align-items:center; justify-content:center; gap:.35rem; white-space:nowrap; }
.category-score svg,.tie-value svg { flex:0 0 auto; width:14px; opacity:.7; }
.category-score.lords svg { color:#e4b95a; }
.category-score.allies svg { color:#6dcaec; }
.category-score.monsters svg { color:#cf7c9a; }
.category-score.locations svg { color:#75c994; }
.tie-value { color:#b9a67f !important; }
.ledger td.total { min-width:68px; color:var(--color-teal); font-weight:700; }
.total strong,.total small { display:block; }
.total strong { font-size:1rem; }
.total small { margin-top:.04rem; color:#5e8587; font-family:var(--font-fa); font-size:.55rem; font-weight:400; }
.ledger tr.winner > td { background:linear-gradient(90deg,rgba(218,166,76,.035),rgba(218,166,76,.075),rgba(218,166,76,.035)); }
.ledger tr.winner td.total,.ledger tr.winner td.name { color:var(--color-amber); }
.ledger tr.winner td.total { text-shadow:0 0 12px rgba(255,155,74,.42); }
.details-control button { display:inline-flex; width:86px; min-height:34px; align-items:center; justify-content:center; gap:.3rem; padding:.35rem .5rem; border:1px solid rgba(77,229,208,.23); border-radius:7px; color:#7da4a5; background:rgba(77,229,208,.035); font-family:var(--font-fa); font-size:.62rem; cursor:pointer; }
.details-control button:hover,.details-control button:focus-visible { border-color:rgba(77,229,208,.55); outline:0; color:var(--color-teal); }
.row-chevron { width:15px; transition:transform .18s ease; }
.score-row.expanded .row-chevron { transform:rotate(180deg); }
.details-row > td { padding:0; background:rgba(0,7,11,.58); font-family:var(--font-fa); }
.score-details { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); gap:1rem; padding:1rem; text-align:right; }
.score-composition { grid-column:1/-1; padding:.9rem 1rem; border:1px solid rgba(70,128,132,.22); border-radius:9px; background:linear-gradient(120deg,rgba(8,31,39,.88),rgba(4,18,24,.75)); }
.composition-heading { display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom:.7rem; color:#9cb5b5; font-size:.7rem; }
.composition-heading span { display:flex; align-items:center; gap:.32rem; }
.composition-heading svg { width:16px; color:var(--color-teal); }
.composition-heading strong { color:var(--color-pearl); font-family:var(--font-mono); font-size:.72rem; }
.score-bar { display:flex; overflow:hidden; height:7px; border-radius:99px; background:rgba(255,255,255,.045); }
.score-bar-segment { width:var(--share); min-width:0; }
.score-bar-segment.lords,.composition-legend .lords i { background:#d9aa4a; }
.score-bar-segment.allies,.composition-legend .allies i { background:#5eb5d5; }
.score-bar-segment.monsters,.composition-legend .monsters i { background:#bc6686; }
.score-bar-segment.locations,.composition-legend .locations i { background:#61b680; }
.composition-legend { display:flex; flex-wrap:wrap; align-items:center; gap:.45rem 1.25rem; margin-top:.7rem; color:#789495; font-size:.61rem; }
.composition-legend span { display:flex; align-items:center; gap:.25rem; }
.composition-legend i { width:7px; height:7px; border-radius:50%; }
.composition-legend b { margin-right:.08rem; color:#b9c8c6; font-family:var(--font-mono); }
.detail-card { min-width:0; padding:.95rem 1rem; border:1px solid rgba(70,128,132,.23); border-radius:9px; background:rgba(7,25,32,.62); }
.detail-card h3 { display:flex; align-items:center; gap:.42rem; margin:0 0 .75rem; color:var(--color-pearl); font-size:.77rem; font-weight:600; }
.detail-card h3 svg { width:17px; color:var(--color-teal); }
.detail-card h3 b { margin-right:auto; color:var(--color-teal); font-family:var(--font-mono); }
.detail-card ul { display:grid; gap:.48rem; margin:0; padding:0; list-style:none; }
.detail-card li { display:flex; align-items:center; gap:.65rem; min-width:0; padding-bottom:.46rem; border-bottom:1px solid rgba(70,128,132,.1); color:#c7d6d3; font-size:.7rem; }
.detail-card li:last-child { padding-bottom:0; border-bottom:0; }
.item-copy { display:grid; min-width:0; }
.item-copy b { overflow:hidden; font-weight:500; text-overflow:ellipsis; white-space:nowrap; }
.item-copy small { overflow:hidden; margin-top:.06rem; color:#67888a; font-size:.59rem; text-overflow:ellipsis; white-space:nowrap; }
.item-copy .copied-location { color:var(--color-teal); white-space:normal; overflow-wrap:anywhere; }
.detail-card li > strong { margin-right:auto; color:var(--color-amber); font-family:var(--font-mono); font-size:.72rem; white-space:nowrap; }
.ally-detail-card li { display:grid; grid-template-columns:minmax(0,1fr) minmax(112px,auto) 44px; }
.ally-detail-card li > strong { width:100%; margin-right:0; text-align:left; }
.ally-values { display:flex; direction:ltr; align-items:center; justify-content:flex-start; gap:.2rem; min-width:112px; margin-right:0; }
.ally-values i { display:grid; place-items:center; min-width:21px; height:21px; padding:0 .2rem; border:1px solid rgba(105,145,148,.25); border-radius:5px; color:#68898b; font-family:var(--font-mono); font-size:.58rem; font-style:normal; }
.ally-values i.counted { border-color:rgba(77,229,208,.5); color:var(--color-teal); background:rgba(77,229,208,.08); }
.empty-detail,.rule-note { margin:.15rem 0 0; color:#66868a; font-size:.66rem; }
.rule-note { margin-top:.58rem; padding-top:.48rem; border-top:1px solid rgba(70,128,132,.15); }
.token-list { display:flex; flex-wrap:wrap; gap:.42rem; }
.token-list span { display:grid; place-items:center; width:30px; height:30px; border:1px solid rgba(218,166,76,.55); border-radius:50%; color:var(--color-amber); background:radial-gradient(circle,rgba(218,166,76,.14),rgba(218,166,76,.035)); font-family:var(--font-mono); font-weight:700; }
.tie-breakers { grid-column:1/-1; display:grid; grid-template-columns:auto auto auto auto; align-items:center; justify-content:center; gap:.6rem 1rem; padding:.85rem 1rem; border:1px dashed rgba(218,166,76,.3); border-radius:9px; color:#94aaa9; font-size:.68rem; }
.tie-breakers span { display:flex; align-items:center; gap:.35rem; }
.tie-breakers .tie-title { color:#c5b48e; font-weight:600; }
.tie-breakers svg,.tie-breakers b { color:var(--color-amber); }
.tie-breakers i { display:grid; place-items:center; width:18px; height:18px; border:1px solid rgba(218,166,76,.35); border-radius:50%; color:#bca470; font-family:var(--font-mono); font-size:.56rem; font-style:normal; }
.tie-arrow { width:15px; color:#536f71 !important; }
.legacy-details { padding:1rem; color:#789497; font-family:var(--font-fa); font-size:.74rem; }
.restart-error { margin:.75rem 0 0; color:#e48a81; font-size:.74rem; }
.score-actions { display:flex; flex-wrap:wrap; justify-content:center; gap:.75rem; margin-top:1.4rem; padding-top:1.25rem; border-top:1px solid rgba(70,128,132,.18); }
.score-action { flex:0 1 180px; min-width:160px; min-height:44px; display:inline-flex; align-items:center; justify-content:center; gap:.5rem; padding:.65rem 1rem; border-radius:9px; font-family:var(--font-fa); font-size:.76rem; font-weight:600; text-decoration:none; cursor:pointer; transition:transform .18s ease,filter .18s ease; }
.score-action:hover { transform:translateY(-1px); filter:brightness(1.08); }
.score-action:focus-visible { outline:2px solid var(--color-teal); outline-offset:3px; }
.score-action.primary { border:1px solid #e9c66c; color:#1d170b; background:linear-gradient(135deg,#f0cf79,#b97b2f); }
.score-action.secondary { border:1px solid rgba(77,229,208,.5); color:var(--color-teal); background:rgba(77,229,208,.06); }
.score-action:disabled { opacity:.55; cursor:wait; transform:none; }
.spinning { animation:spin .8s linear infinite; }
@keyframes spin { to { transform:rotate(360deg); } }
@media (max-width:820px) {
  .overlay-backdrop { align-items:flex-start; padding:8px; }
  .overlay-panel { width:100%; max-height:calc(100dvh - 16px); padding:1rem .75rem; border-radius:13px; }
  .score-hero { align-items:stretch; flex-direction:column; gap:1rem; margin-bottom:1.15rem; }
  .trophy-mark { width:46px; height:46px; border-radius:13px; }
  .title-block p:last-child { font-size:.68rem; }
  .winner-summary { width:100%; min-width:0; }
  .ledger { min-width:900px; }
  .score-details { grid-template-columns:1fr; }
  .score-composition,.tie-breakers { grid-column:auto; }
  .tie-breakers { grid-template-columns:1fr; justify-items:start; }
  .tie-arrow { display:none; }
  .score-actions { flex-direction:column-reverse; }
  .score-action { width:100%; flex-basis:auto; }
}
@media (max-width:480px) {
  .title-block { align-items:flex-start; }
  .title-block p:last-child { line-height:1.7; }
  .score-details { gap:.75rem; padding:.75rem; }
  .score-composition,.detail-card { padding:.8rem; }
  .composition-heading { align-items:flex-start; flex-direction:column; gap:.35rem; }
}
@media (prefers-reduced-motion:reduce) {
  .score-row,.row-chevron,.score-action { transition:none; }
  .spinning { animation:none; }
}
</style>
