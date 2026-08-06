<!-- resources/js/Pages/Home.vue -->
<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import GameCard from '../Components/GameCard.vue';

const playerCount = ref(4);
const joinCode = ref('');
const showSettings = ref(false);
const disableSevenLordsTrigger = ref(false);

const showcase = [
  { race: 'octopus', value: 3 }, { race: 'crab', value: 5 }, { race: 'seahorse', value: 2 },
  { race: 'jellyfish', value: 4 }, { race: 'nautilus', value: 1 },
];

function createRoom() {
  router.post('/rooms', {
    player_count: playerCount.value,
    disable_seven_lords_trigger: disableSevenLordsTrigger.value,
  });
}
function joinRoom() {
  const code = joinCode.value.trim().toUpperCase();
  if (code) router.visit(`/rooms/${code}`);
}
</script>

<template>
  <div class="home">
    <section class="hero">
      <div class="card-fan">
        <div v-for="(c, i) in showcase" :key="i" class="fan-item" :style="{ '--i': i }">
          <GameCard :race="c.race" :value="c.value" type="ally" />
        </div>
      </div>
      <h1 class="title">اعماق</h1>
      <p class="subtitle">نبردی برای فرمانروایی بر اعماق اقیانوس</p>
    </section>

    <section class="panel">
      <div class="block">
        <p class="eyebrow">اتاق جدید</p>
        <label class="field">
          تعداد بازیکنان
          <select v-model.number="playerCount">
            <option v-for="n in [2, 3, 4]" :key="n" :value="n">{{ n }}</option>
          </select>
        </label>

        <button class="btn-link" @click="showSettings = !showSettings">
          {{ showSettings ? 'بستن تنظیمات' : 'تنظیمات بازی' }}
        </button>
        <div v-if="showSettings" class="settings-box">
          <label class="checkbox-field">
            <input type="checkbox" v-model="disableSevenLordsTrigger" />
            پایان بازی فقط با اتمام لردهای دربار (نه با هفتمین لرد بازیکن)
          </label>
        </div>

        <button class="btn-amber" @click="createRoom">ساخت اتاق</button>
      </div>

      <div class="divider"></div>

      <div class="block">
        <p class="eyebrow">پیوستن به اتاق</p>
        <input v-model="joinCode" placeholder="کد اتاق" maxlength="8" @keyup.enter="joinRoom" />
        <button class="btn-outline" @click="joinRoom">پیوستن</button>
      </div>
    </section>
  </div>
</template>

<style scoped>
.home { min-height: 100vh; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 3rem; background: radial-gradient(ellipse at top, rgba(53, 216, 196, 0.07), transparent 55%), var(--color-abyss); padding: 2rem; }
.hero { text-align: center; }
.card-fan { display: flex; justify-content: center; margin-bottom: 1.5rem; height: 140px; }
.fan-item { margin-inline-start: -28px; transform: rotate(calc((var(--i) - 2) * 8deg)); transition: transform 0.2s ease; }
.fan-item:first-child { margin-inline-start: 0; }
.fan-item:hover { transform: rotate(calc((var(--i) - 2) * 8deg)) translateY(-10px); }
.title { font-family: var(--font-display); font-size: 3rem; letter-spacing: 0.05em; color: var(--color-pearl); margin: 0; }
.subtitle { font-family: var(--font-fa); color: var(--color-pearl-dim); margin-top: 0.5rem; }
.panel { background: var(--color-trench); border: 1px solid var(--color-current); border-radius: 16px; padding: 2rem 2.5rem; display: flex; gap: 2rem; align-items: flex-start; width: min(90vw, 560px); }
.block { flex: 1; display: flex; flex-direction: column; gap: 0.75rem; text-align: center; }
.eyebrow { font-family: var(--font-fa); font-size: 0.8rem; color: var(--color-pearl-dim); }
.field { font-family: var(--font-fa); display: flex; flex-direction: column; gap: 0.3rem; color: var(--color-pearl-dim); font-size: 0.85rem; }
select, input[type="text"], input:not([type]) { font-family: var(--font-mono); background: var(--color-abyss); border: 1px solid var(--color-current); border-radius: 8px; padding: 0.5rem 0.75rem; color: var(--color-pearl); text-align: center; }
select:focus-visible, input:focus-visible { outline: 2px solid var(--color-teal); outline-offset: 2px; }
.btn-link { background: none; border: none; color: var(--color-teal); font-family: var(--font-fa); font-size: 0.78rem; cursor: pointer; text-decoration: underline; }
.settings-box { background: var(--color-abyss); border: 1px solid var(--color-current); border-radius: 8px; padding: 0.75rem; text-align: right; }
.checkbox-field { display: flex; align-items: center; gap: 0.5rem; font-family: var(--font-fa); font-size: 0.8rem; color: var(--color-pearl-dim); cursor: pointer; }
.divider { width: 1px; align-self: stretch; background: var(--color-current); }
.btn-amber { font-family: var(--font-fa); background: var(--color-amber); color: var(--color-abyss); border: none; border-radius: 8px; padding: 0.6rem 1.2rem; font-weight: 600; cursor: pointer; }
.btn-amber:focus-visible { outline: 2px solid var(--color-pearl); outline-offset: 2px; }
.btn-outline { font-family: var(--font-fa); background: transparent; color: var(--color-teal); border: 1px solid var(--color-teal); border-radius: 8px; padding: 0.6rem 1.2rem; font-weight: 600; cursor: pointer; }
.btn-outline:focus-visible { outline: 2px solid var(--color-teal); outline-offset: 2px; }
@media (max-width: 480px) { .panel { flex-direction: column; } .divider { width: 100%; height: 1px; } }
</style>