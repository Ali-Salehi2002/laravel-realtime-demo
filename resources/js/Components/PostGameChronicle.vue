<script setup>
import { computed } from 'vue';
import { Icon } from '@iconify/vue';
import { buildPostGameChronicle } from '../postGameChronicle';

const props = defineProps({
  finalScores: { type: Object, required: true },
  winnerSeat: { type: [Number, String], required: true },
  seatNames: { type: Object, default: () => ({}) },
});

const chronicle = computed(() => buildPostGameChronicle(props.finalScores, props.winnerSeat));

const awardDefinitions = {
  master_of_court: {
    title: 'بیشترین لرد',
    icon: 'mdi:crown-outline',
    tone: 'court',
    unit: 'لرد',
  },
  alliance_builder: {
    title: 'بیشترین هم‌پیمان',
    icon: 'mdi:cards-playing-outline',
    tone: 'allies',
    unit: 'هم‌پیمان',
  },
  monster_hunter: {
    title: 'بیشترین نشان هیولا',
    icon: 'game-icons:fish-monster',
    tone: 'monster',
    unit: 'نشان',
  },
  realm_keeper: {
    title: 'بیشترین منطقه',
    icon: 'mdi:map-marker-radius-outline',
    tone: 'locations',
    unit: 'منطقه',
  },
  pearl_baron: {
    title: 'بیشترین مروارید',
    icon: 'game-icons:pearl-necklace',
    tone: 'pearls',
    unit: 'مروارید',
  },
};

const statDefinitions = [
  { key: 'total_points', label: 'امتیاز در بازی', icon: 'mdi:star-four-points-outline' },
  { key: 'lords', label: 'لرد به‌خدمت‌گرفته', icon: 'mdi:crown-outline' },
  { key: 'allies', label: 'هم‌پیمان معتبر', icon: 'mdi:cards-playing-outline' },
  { key: 'monster_tokens', label: 'نشان هیولا', icon: 'game-icons:fish-monster' },
  { key: 'locations', label: 'منطقهٔ کنترل‌شده', icon: 'mdi:map-marker-radius-outline' },
];

function seatLabel(seatIndex) {
  return props.seatNames?.[seatIndex] || `بازیکن ${Number(seatIndex) + 1}`;
}

function awardNames(award) {
  return award.seat_indices.map(seatLabel).join(' و ');
}

function formatNumber(value) {
  return Number(value ?? 0).toLocaleString('fa-IR');
}

function awardValue(award) {
  const definition = awardDefinitions[award.key];
  return `${formatNumber(award.value)} ${definition?.unit ?? ''}`.trim();
}
</script>

<template>
  <section class="chronicle" aria-label="خلاصهٔ بازی">
    <div class="match-totals" aria-label="آمار کلی بازی">
      <article v-for="stat in statDefinitions" :key="stat.key">
        <Icon :icon="stat.icon" aria-hidden="true" />
        <span><b>{{ formatNumber(chronicle.stats[stat.key]) }}</b><small>{{ stat.label }}</small></span>
      </article>
    </div>

    <section class="honours" aria-labelledby="honours-title">
      <header>
        <h3 id="honours-title">برترین‌های بازی</h3>
      </header>

      <div v-if="chronicle.awards.length" class="award-grid">
        <article
          v-for="award in chronicle.awards"
          :key="award.key"
          class="award-card"
          :class="awardDefinitions[award.key]?.tone"
        >
          <span class="award-icon"><Icon :icon="awardDefinitions[award.key]?.icon" /></span>
          <div class="award-copy">
            <small>{{ awardDefinitions[award.key]?.title }}</small>
            <strong>{{ awardNames(award) }}</strong>
          </div>
          <b class="award-value">{{ awardValue(award) }}</b>
          <span v-if="award.seat_indices.length > 1" class="shared-award">مشترک</span>
        </article>
      </div>
      <p v-else class="empty-chronicle">آمار کافی برای مقایسه وجود ندارد.</p>
    </section>
  </section>
</template>

<style scoped>
.chronicle { display:grid; gap:1rem; text-align:right; }
.match-totals { display:grid; grid-template-columns:repeat(5,minmax(0,1fr)); gap:.55rem; }
.match-totals article { min-width:0; display:flex; align-items:center; gap:.55rem; padding:.7rem .75rem; border:1px solid rgba(70,128,132,.24); border-radius:9px; background:rgba(4,20,27,.62); }
.match-totals svg { width:19px; flex:0 0 auto; color:var(--color-teal); }
.match-totals span { display:grid; min-width:0; }
.match-totals b { color:#dce9e6; font:700 .86rem var(--font-mono); }
.match-totals small { overflow:hidden; color:#638286; font-size:.55rem; text-overflow:ellipsis; white-space:nowrap; }
.honours { padding:1rem; border:1px solid rgba(70,128,132,.24); border-radius:13px; background:rgba(1,10,15,.42); }
.honours > header { margin-bottom:.85rem; text-align:right; }
.honours h3 { margin:0; color:#dce7e4; font-size:.92rem; }
.award-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(205px,1fr)); gap:.65rem; }
.award-card { --award:#77bdb3; min-width:0; position:relative; display:grid; grid-template-columns:40px minmax(0,1fr); align-items:center; gap:.5rem .65rem; min-height:78px; padding:.65rem .75rem; overflow:hidden; border:1px solid color-mix(in srgb,var(--award) 32%,#29464c); border-radius:10px; background:linear-gradient(135deg,color-mix(in srgb,var(--award) 7%,#071a21),#031016); }
.award-card.court { --award:#d7ad50; }.award-card.allies { --award:#67b5d5; }.award-card.monster { --award:#c87591; }.award-card.locations { --award:#67bf86; }.award-card.pearls { --award:#b9dad5; }
.award-icon { width:39px; height:39px; display:grid; place-items:center; border:1px solid color-mix(in srgb,var(--award) 46%,transparent); border-radius:10px; color:var(--award); background:color-mix(in srgb,var(--award) 9%,transparent); }
.award-icon svg { width:21px; height:21px; }
.award-copy { display:grid; min-width:0; }
.award-copy small { color:color-mix(in srgb,var(--award) 72%,#b9c9c7); font-size:.56rem; }
.award-copy strong { overflow:hidden; margin-top:.08rem; color:#e4ece9; font-size:.75rem; text-overflow:ellipsis; white-space:nowrap; }
.award-value { grid-column:1/-1; justify-self:start; color:var(--award); font:600 .61rem var(--font-mono); }
.shared-award { position:absolute; top:6px; left:6px; padding:.12rem .3rem; border-radius:99px; color:#9db3b1; background:rgba(255,255,255,.05); font-size:.48rem; }
.empty-chronicle { margin:1rem; color:#6e888a; font-size:.7rem; text-align:center; }
@media (max-width:820px) { .match-totals { grid-template-columns:repeat(2,minmax(0,1fr)); }.match-totals article:first-child { grid-column:1/-1; }.award-grid { grid-template-columns:1fr; } }
@media (max-width:480px) { .match-totals { grid-template-columns:1fr; }.match-totals article:first-child { grid-column:auto; }.honours { padding:.75rem; } }
@media (prefers-reduced-motion:reduce) { .award-card { transition:none; } }
</style>
