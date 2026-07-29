<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { ref, onMounted, onUnmounted } from 'vue';
import { makeEcho } from '../echo';

const props = defineProps({ roomCode: String, status: String, playerCount: Number, seats: Array });
const page = usePage();
const displayName = ref('');
const liveSeats = ref(props.seats);
const liveStatus = ref(props.status);
let echo;

onMounted(() => {
  echo = makeEcho(null); // public channel only needs no token
  echo.channel(`games.${props.roomCode}`).listen('.state.updated', (e) => {
    liveStatus.value = e.state.turn ? 'active' : liveStatus.value;
    // seats_public doesn't carry display_name — join lobby.seats (from page load) with live pearls/etc. here once the board UI needs it
  });
});
onUnmounted(() => echo?.disconnect());

function join(seatIndex) {
  router.post(`/rooms/${props.roomCode}/join`, { seat_index: seatIndex, display_name: displayName.value }, {
    onSuccess: () => {
      const token = page.props.flash?.rejoin_token;
      if (token) localStorage.setItem(`abyss:${props.roomCode}:seat:${seatIndex}`, token);
    },
  });
}
function start() { router.post(`/rooms/${props.roomCode}/start`); }
</script>