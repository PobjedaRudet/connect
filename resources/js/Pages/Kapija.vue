<script setup>
import { Head, usePage } from '@inertiajs/vue3';
import { ref, computed, onMounted, onUnmounted } from 'vue';
import axios from 'axios';

const page = usePage();
const userFunkcija = computed(() => String(page.props?.auth?.user?.funkcija ?? '').trim());
const isAdminUser = computed(() => !!(page.props?.auth?.user?.isadmin || page.props?.auth?.user?.is_admin));
// Treća lica: Kapija/PPZ rade na ekranu Kapija, HR samo vidi ko je u krugu.
const canTrecaLicaKapija = computed(() => isAdminUser.value || ['Kapija', 'Šef PPZ', 'PPZ'].includes(userFunkcija.value));
const canTrecaLicaUKrugu = computed(() => canTrecaLicaKapija.value || ['HR', 'Šef HR'].includes(userFunkcija.value));

const now = ref(new Date());
const stats = ref({ totalEmployees: 0, currentlyWorking: 0, checkedOutToday: 0, totalCheckedInToday: 0, activePasses: 0, percentage: 0 });
const recentRecords = ref([]);
const passes = ref([]);
// Treća lica u krugu (broj otvorenih posjeta); null = korisnik nema pravo vidjeti.
const thirdPartiesPresent = ref(null);
const thirdPartyAnnouncements = ref([]);

// Hitni ulaz trećih lica (Kapija, Šef PPZ, PPZ, admin — backend šalje canEmergency).
const canEmergency = ref(false);
const emergencyRequests = ref([]);
const emergencyOpen = ref(false);
const emergencySaving = ref(false);
const emergencyBusy = ref(null);
const emergencyErrors = ref({});
const emergencyNotice = ref(null);
const emptyEmergency = () => ({ first_name: '', last_name: '', company_name: '', id_card_number: '', vehicle_registration: '', reason: '' });
const emergencyForm = ref(emptyEmergency());
const pendingEmergencyCount = computed(() => emergencyRequests.value.filter((r) => r.status === 'pending').length);
let noticeTimer = null;
// Kapija/PPZ idu na ekran Kapija za treća lica, HR na spisak "u krugu".
const trecaLicaHref = computed(() => canTrecaLicaKapija.value ? '/treca-lica/kapija' : '/treca-lica/u-krugu');

let clockInterval = null;
let dataInterval = null;

function updateClock() { now.value = new Date(); }

async function fetchData() {
    try {
        const { data } = await axios.get('/kapija/data');
        stats.value = data.stats;
        recentRecords.value = data.recentRecords;
        passes.value = data.passes;
        thirdPartiesPresent.value = data.thirdPartiesPresent ?? null;
        thirdPartyAnnouncements.value = data.thirdPartyAnnouncements ?? [];
        canEmergency.value = !!data.canEmergency;
        emergencyRequests.value = data.emergencyRequests ?? [];
    } catch (e) { console.error('Kapija fetch error', e); }
}

onMounted(() => {
    fetchData();
    clockInterval = setInterval(updateClock, 1000);
    dataInterval = setInterval(fetchData, 3000);
});
onUnmounted(() => { clearInterval(clockInterval); clearInterval(dataInterval); clearTimeout(noticeTimer); });

function showNotice(type, text) {
    emergencyNotice.value = { type, text };
    clearTimeout(noticeTimer);
    noticeTimer = setTimeout(() => { emergencyNotice.value = null; }, 6000);
}

function firstError(e, fallback) {
    const errors = e?.response?.data?.errors;
    if (errors) {
        const first = Object.values(errors)[0];
        return Array.isArray(first) ? first[0] : String(first);
    }
    return e?.response?.data?.message || fallback;
}

function openEmergency() {
    emergencyForm.value = emptyEmergency();
    emergencyErrors.value = {};
    emergencyOpen.value = true;
}

async function submitEmergency() {
    emergencySaving.value = true;
    emergencyErrors.value = {};
    try {
        const { data } = await axios.post('/treca-lica/hitni', emergencyForm.value);
        emergencyOpen.value = false;
        showNotice('success', data.message || 'Zahtjev za hitni ulaz je poslan.');
        fetchData();
    } catch (e) {
        if (e?.response?.status === 422) {
            const errs = {};
            Object.entries(e.response.data.errors ?? {}).forEach(([k, v]) => { errs[k] = Array.isArray(v) ? v[0] : v; });
            emergencyErrors.value = errs;
        } else {
            emergencyErrors.value = { general: firstError(e, 'Zahtjev nije poslan. Pokušajte ponovo.') };
        }
    } finally {
        emergencySaving.value = false;
    }
}

async function enterEmergency(r) {
    emergencyBusy.value = r.id;
    try {
        const { data } = await axios.post(`/treca-lica/hitni/${r.id}/ulaz`);
        showNotice('success', data.message || 'Upisan hitni ulaz.');
    } catch (e) {
        showNotice('error', firstError(e, 'Ulaz nije upisan.'));
    } finally {
        emergencyBusy.value = null;
        fetchData();
    }
}

async function exitEmergency(r) {
    if (!r.visit) return;
    emergencyBusy.value = r.id;
    try {
        const { data } = await axios.post(`/treca-lica/posjete/${r.visit.id}/izlaz`);
        showNotice('success', data.message || 'Upisan izlaz.');
    } catch (e) {
        showNotice('error', firstError(e, 'Izlaz nije upisan.'));
    } finally {
        emergencyBusy.value = null;
        fetchData();
    }
}

function emergencyTime(iso) {
    if (!iso) return '';
    return new Date(iso).toLocaleTimeString('hr-HR', { hour: '2-digit', minute: '2-digit' });
}

const emergencyBadge = {
    pending: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    approved: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
    rejected: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
};
const emergencyLabel = { pending: 'Čeka odobrenje', approved: 'Odobreno', rejected: 'Odbijeno' };

const formattedDate = computed(() => {
    const d = now.value;
    const days = ['Nedjelja','Ponedjeljak','Utorak','Srijeda','Četvrtak','Petak','Subota'];
    const months = ['januar','februar','mart','april','maj','juni','juli','august','septembar','oktobar','novembar','decembar'];
    return `${days[d.getDay()]}, ${d.getDate()}. ${months[d.getMonth()]} ${d.getFullYear()}.`;
});
const formattedTime = computed(() => now.value.toLocaleTimeString('hr-HR', { hour: '2-digit', minute: '2-digit', second: '2-digit' }));

// SVG circular progress
const radius = 54;
const circumference = 2 * Math.PI * radius;
const strokeDashoffset = computed(() => circumference - (stats.value.percentage / 100) * circumference);
const progressColor = computed(() => {
    const p = stats.value.percentage;
    if (p >= 75) return '#22c55e';
    if (p >= 40) return '#eab308';
    return '#ef4444';
});
</script>

<template>
    <Head title="Kapija" />

    <div class="min-h-screen bg-gray-100 dark:bg-gray-950 p-4 md:p-6">
        <!-- Header -->
        <div class="max-w-7xl mx-auto mb-6 flex items-center justify-between">
            <div>
                <h1 class="text-2xl font-bold text-gray-800 dark:text-white">Kapija — Pregled</h1>
                <p class="text-sm text-gray-500 dark:text-gray-400">Praćenje prijava, odjava i izlaznica u realnom vremenu</p>
            </div>
            <div class="flex items-center gap-4">
                <button v-if="canEmergency" type="button" @click="openEmergency"
                    class="relative inline-flex items-center gap-1.5 rounded-lg bg-red-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-red-700 focus:outline-none focus:ring-2 focus:ring-red-500 focus:ring-offset-2 dark:focus:ring-offset-gray-950">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/></svg>
                    Hitni ulaz
                    <span v-if="pendingEmergencyCount" class="absolute -top-2 -right-2 min-w-[1.25rem] h-5 px-1 rounded-full bg-amber-400 text-[11px] font-bold leading-5 text-gray-900 text-center ring-2 ring-gray-100 dark:ring-gray-950">{{ pendingEmergencyCount }}</span>
                </button>
                <a v-if="canTrecaLicaKapija" href="/treca-lica/kapija" class="inline-flex items-center gap-1 text-sm text-blue-600 hover:underline dark:text-blue-400">
                    Treća lica
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
                <a v-else-if="canTrecaLicaUKrugu" href="/treca-lica/u-krugu" class="inline-flex items-center gap-1 text-sm text-blue-600 hover:underline dark:text-blue-400">
                    Treća lica u krugu
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
                <a href="/kapija/poredjenje" class="inline-flex items-center gap-1 text-sm text-blue-600 hover:underline dark:text-blue-400">
                    Poređenje ulaza/izlaza
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
                <a href="/" class="inline-flex items-center gap-1 text-sm text-blue-600 hover:underline dark:text-blue-400">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
                    Početna
                </a>
            </div>
        </div>

        <div class="max-w-7xl mx-auto space-y-6">

            <!-- Hitni ulaz: poruka i današnji zahtjevi (kompaktno) -->
            <div v-if="emergencyNotice" class="rounded-lg px-4 py-2 text-sm font-medium"
                :class="emergencyNotice.type === 'success' ? 'bg-green-50 text-green-800 ring-1 ring-green-200 dark:bg-green-900/30 dark:text-green-300 dark:ring-green-800' : 'bg-red-50 text-red-800 ring-1 ring-red-200 dark:bg-red-900/30 dark:text-red-300 dark:ring-red-800'">
                {{ emergencyNotice.text }}
            </div>
            <div v-if="canEmergency && emergencyRequests.length" class="bg-white dark:bg-gray-800 rounded-xl shadow-sm border-l-4 border-red-500 px-4 py-3">
                <div class="flex items-center justify-between mb-2">
                    <h2 class="text-sm font-semibold text-gray-700 dark:text-gray-200">Hitni ulazi danas</h2>
                    <span v-if="pendingEmergencyCount" class="text-xs text-amber-700 dark:text-amber-300">{{ pendingEmergencyCount }} čeka odobrenje službe ZNR i PPZ</span>
                </div>
                <div class="flex gap-3 overflow-x-auto pb-1">
                    <div v-for="r in emergencyRequests" :key="r.id"
                        class="shrink-0 w-72 rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900/40 px-3 py-2">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="text-sm font-semibold text-gray-800 dark:text-gray-100 truncate" :title="r.full_name">{{ r.full_name }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400 truncate" :title="r.reason">{{ r.company_name }}<span v-if="r.vehicle_registration"> · {{ r.vehicle_registration }}</span></p>
                            </div>
                            <span class="shrink-0 px-2 py-0.5 rounded-full text-[11px] font-semibold" :class="emergencyBadge[r.status] || 'bg-gray-100 text-gray-600'">{{ emergencyLabel[r.status] || r.status }}</span>
                        </div>
                        <div class="mt-2 flex items-center justify-between gap-2 text-xs">
                            <span class="text-gray-500 dark:text-gray-400 truncate">
                                <template v-if="r.visit">Ušao {{ emergencyTime(r.visit.entered_at) }}<template v-if="r.visit.exited_at">, izašao {{ emergencyTime(r.visit.exited_at) }}</template></template>
                                <template v-else-if="r.status === 'rejected'">Ulaz nije dozvoljen</template>
                                <template v-else-if="r.expired">Odobrenje isteklo</template>
                                <template v-else>Zahtjev {{ emergencyTime(r.created_at) }}</template>
                            </span>
                            <button v-if="r.can_enter" type="button" :disabled="emergencyBusy === r.id" @click="enterEmergency(r)"
                                class="shrink-0 rounded-md bg-green-600 px-2.5 py-1 font-semibold text-white hover:bg-green-700 disabled:opacity-50">Upiši ulaz</button>
                            <button v-else-if="r.visit && !r.visit.exited_at" type="button" :disabled="emergencyBusy === r.id" @click="exitEmergency(r)"
                                class="shrink-0 rounded-md bg-gray-800 px-2.5 py-1 font-semibold text-white hover:bg-gray-700 dark:bg-gray-600 dark:hover:bg-gray-500 disabled:opacity-50">Upiši izlaz</button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 1: Stats cards -->
            <div class="grid grid-cols-2 gap-4 lg:grid-cols-6">
                <!-- Sat i Datum -->
                <div class="col-span-2 lg:col-span-1 bg-white dark:bg-gray-800 rounded-xl shadow p-5 flex flex-col items-center justify-center">
                    <div class="text-3xl font-bold text-gray-800 dark:text-white tabular-nums tracking-tight">{{ formattedTime }}</div>
                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400 text-center">{{ formattedDate }}</div>
                </div>

                <!-- Circular gauge: Procenat prisutnosti -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 flex flex-col items-center justify-center">
                    <svg width="120" height="120" viewBox="0 0 120 120" class="mb-1">
                        <circle cx="60" cy="60" :r="radius" fill="none" stroke="#e5e7eb" stroke-width="10" class="dark:stroke-gray-700" />
                        <circle cx="60" cy="60" :r="radius" fill="none" :stroke="progressColor" stroke-width="10"
                            stroke-linecap="round" :stroke-dasharray="circumference" :stroke-dashoffset="strokeDashoffset"
                            transform="rotate(-90 60 60)" class="transition-all duration-700" />
                        <text x="60" y="56" text-anchor="middle" class="fill-gray-800 dark:fill-white text-2xl font-bold" dominant-baseline="middle">
                            {{ stats.percentage }}%
                        </text>
                        <text x="60" y="75" text-anchor="middle" class="fill-gray-400 text-[10px]">prisutnost</text>
                    </svg>
                </div>

                <!-- Trenutno prijavljeno -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 flex flex-col items-center justify-center">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="w-3 h-3 rounded-full bg-green-500 animate-pulse"></span>
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Trenutno radi</span>
                    </div>
                    <div class="text-4xl font-bold text-green-600 dark:text-green-400">{{ stats.currentlyWorking }}</div>
                    <div class="text-xs text-gray-400 mt-1">od {{ stats.totalEmployees }} uposlenika</div>
                </div>

                <!-- Odjavljeno danas -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 flex flex-col items-center justify-center">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="w-3 h-3 rounded-full bg-red-400"></span>
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Odjavljeno</span>
                    </div>
                    <div class="text-4xl font-bold text-red-500 dark:text-red-400">{{ stats.checkedOutToday }}</div>
                    <div class="text-xs text-gray-400 mt-1">danas ukupno</div>
                </div>

                <!-- Aktivne izlaznice -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow p-5 flex flex-col items-center justify-center">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="w-3 h-3 rounded-full bg-yellow-400"></span>
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Izlaznice</span>
                    </div>
                    <div class="text-4xl font-bold text-yellow-600 dark:text-yellow-400">{{ stats.activePasses }}</div>
                    <div class="text-xs text-gray-400 mt-1">aktivne sada</div>
                </div>

                <!-- Treća lica u krugu -->
                <component :is="canTrecaLicaUKrugu ? 'a' : 'div'" :href="canTrecaLicaUKrugu ? '/treca-lica/u-krugu' : undefined"
                    class="group bg-white dark:bg-gray-800 rounded-xl shadow p-5 flex flex-col items-center justify-center ring-1 ring-transparent hover:ring-cyan-300 transition">
                    <div class="flex items-center gap-2 mb-1">
                        <span class="w-3 h-3 rounded-full bg-cyan-500"></span>
                        <span class="text-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">Treća lica u krugu</span>
                    </div>
                    <div class="text-4xl font-bold text-cyan-600 dark:text-cyan-400">{{ thirdPartiesPresent ?? '—' }}</div>
                    <div v-if="canTrecaLicaUKrugu" class="text-xs text-cyan-600 group-hover:underline mt-1">prikaži spisak →</div>
                    <div v-else class="text-xs text-gray-400 mt-1">trenutno u krugu</div>
                </component>
            </div>

            <!-- Row 2: Horizontal bar -->
            <div class="bg-white dark:bg-gray-800 rounded-xl shadow px-5 py-3">
                <div class="flex items-center justify-between text-xs text-gray-500 dark:text-gray-400 mb-1">
                    <span>Prijavljeni / Ukupno uposlenika</span>
                    <span class="font-medium text-gray-700 dark:text-gray-200">{{ stats.currentlyWorking }} / {{ stats.totalEmployees }}</span>
                </div>
                <div class="w-full bg-gray-200 dark:bg-gray-700 rounded-full h-3">
                    <div class="h-3 rounded-full transition-all duration-700"
                        :style="{ width: stats.percentage + '%', backgroundColor: progressColor }"></div>
                </div>
            </div>

            <!-- Row 3: Tables -->
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Panel: Zadnjih 10 prijava/odjava -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow">
                    <div class="px-5 py-4 border-b dark:border-gray-700">
                        <h2 class="text-base font-semibold text-gray-800 dark:text-white">Zadnjih 10 prijava / odjava</h2>
                    </div>
                    <div class="p-5">
                        <div v-if="recentRecords.length === 0" class="text-gray-400 text-sm text-center py-4">Nema podataka za danas.</div>
                        <table v-else class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                    <th class="pb-3">Uposlenik</th>
                                    <th class="pb-3">Vrijeme</th>
                                    <th class="pb-3 text-right">Tip</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="r in recentRecords" :key="r.id" class="border-t dark:border-gray-700">
                                    <td class="py-2.5 text-gray-800 dark:text-gray-200 font-medium">{{ r.employee }}</td>
                                    <td class="py-2.5 text-gray-500 dark:text-gray-400 tabular-nums">{{ r.time }}</td>
                                    <td class="py-2.5 text-right">
                                        <span :class="r.type === 'prijava'
                                            ? 'bg-green-100 text-green-700 dark:bg-green-900/50 dark:text-green-300'
                                            : 'bg-red-100 text-red-700 dark:bg-red-900/50 dark:text-red-300'"
                                            class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold">
                                            {{ r.type }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Panel: Izlaznice danas -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow">
                    <div class="px-5 py-4 border-b dark:border-gray-700">
                        <h2 class="text-base font-semibold text-gray-800 dark:text-white">Izlaznice danas</h2>
                    </div>
                    <div class="p-5">
                        <div v-if="passes.length === 0" class="text-gray-400 text-sm text-center py-4">Nema izlaznica za danas.</div>
                        <table v-else class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                    <th class="pb-3">Uposlenik</th>
                                    <th class="pb-3">Izlaz</th>
                                    <th class="pb-3">Povratak</th>
                                    <th class="pb-3 text-right">Tip</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="p in passes" :key="p.id" class="border-t dark:border-gray-700">
                                    <td class="py-2.5 text-gray-800 dark:text-gray-200 font-medium">{{ p.employee }}</td>
                                    <td class="py-2.5 text-gray-500 dark:text-gray-400 tabular-nums">{{ p.start_time }}</td>
                                    <td class="py-2.5 text-gray-500 dark:text-gray-400 tabular-nums">{{ p.end_time || '—' }}</td>
                                    <td class="py-2.5 text-right">
                                        <span :class="p.type === 'privatni'
                                            ? 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/50 dark:text-yellow-300'
                                            : 'bg-blue-100 text-blue-700 dark:bg-blue-900/50 dark:text-blue-300'"
                                            class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold">
                                            {{ p.type }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Panel: Treća lica — aktivne najave -->
                <div class="bg-white dark:bg-gray-800 rounded-xl shadow">
                    <div class="px-5 py-4 border-b dark:border-gray-700 flex items-center justify-between gap-2">
                        <h2 class="text-base font-semibold text-gray-800 dark:text-white">Treća lica — aktivne najave</h2>
                        <a v-if="canTrecaLicaUKrugu" :href="trecaLicaHref" class="text-xs text-blue-600 hover:underline dark:text-blue-400 whitespace-nowrap">
                            U krugu: <span class="font-semibold">{{ thirdPartiesPresent ?? '—' }}</span> →
                        </a>
                        <span v-else class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">U krugu: <span class="font-semibold">{{ thirdPartiesPresent ?? '—' }}</span></span>
                    </div>
                    <div class="p-5">
                        <div v-if="thirdPartyAnnouncements.length === 0" class="text-gray-400 text-sm text-center py-4">Danas nema najava koje važe.</div>
                        <table v-else class="w-full text-sm">
                            <thead>
                                <tr class="text-left text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                    <th class="pb-3">Firma</th>
                                    <th class="pb-3">Važi do</th>
                                    <th class="pb-3 text-right">Lica</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="a in thirdPartyAnnouncements" :key="a.id" class="border-t dark:border-gray-700">
                                    <td class="py-2.5">
                                        <div class="text-gray-800 dark:text-gray-200 font-medium">{{ a.company }}</div>
                                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ a.service }}<span v-if="a.form_number"> · {{ a.form_number }}</span></div>
                                    </td>
                                    <td class="py-2.5 text-gray-500 dark:text-gray-400 tabular-nums whitespace-nowrap">{{ a.valid_to }}</td>
                                    <td class="py-2.5 text-right whitespace-nowrap">
                                        <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-200">{{ a.persons }}</span>
                                        <span v-if="a.in_premises" class="ml-1 inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold bg-cyan-100 text-cyan-800 dark:bg-cyan-900/50 dark:text-cyan-300">{{ a.in_premises }} u krugu</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>
        <!-- Modal: zahtjev za hitni ulaz -->
        <div v-if="emergencyOpen" class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/60 p-4" @click.self="emergencyOpen = false">
            <form class="w-full max-w-lg max-h-full overflow-y-auto rounded-xl bg-white dark:bg-gray-800 p-5 shadow-xl" @submit.prevent="submitEmergency">
                <div class="flex items-start justify-between mb-1">
                    <h2 class="text-lg font-semibold text-gray-800 dark:text-white">Zahtjev za hitni ulaz</h2>
                    <button type="button" class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200" @click="emergencyOpen = false" aria-label="Zatvori">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">Za nenajavljeno lice. Ulaz je moguć tek kad služba ZNR i PPZ odobri zahtjev (mail im ide odmah).</p>
                <p v-if="emergencyErrors.general" class="mb-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800 dark:bg-red-900/30 dark:text-red-300">{{ emergencyErrors.general }}</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="block text-sm text-gray-700 dark:text-gray-300">Ime
                        <input v-model="emergencyForm.first_name" type="text" maxlength="100" required class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-gray-600 dark:text-gray-100 focus:border-red-500 focus:ring-red-500">
                        <span v-if="emergencyErrors.first_name" class="mt-1 block text-xs text-red-600">{{ emergencyErrors.first_name }}</span>
                    </label>
                    <label class="block text-sm text-gray-700 dark:text-gray-300">Prezime
                        <input v-model="emergencyForm.last_name" type="text" maxlength="100" required class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-gray-600 dark:text-gray-100 focus:border-red-500 focus:ring-red-500">
                        <span v-if="emergencyErrors.last_name" class="mt-1 block text-xs text-red-600">{{ emergencyErrors.last_name }}</span>
                    </label>
                    <label class="block text-sm text-gray-700 dark:text-gray-300">Firma
                        <input v-model="emergencyForm.company_name" type="text" maxlength="255" required class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-gray-600 dark:text-gray-100 focus:border-red-500 focus:ring-red-500">
                        <span v-if="emergencyErrors.company_name" class="mt-1 block text-xs text-red-600">{{ emergencyErrors.company_name }}</span>
                    </label>
                    <label class="block text-sm text-gray-700 dark:text-gray-300">Broj lične karte
                        <input v-model="emergencyForm.id_card_number" type="text" maxlength="30" required class="mt-1 w-full rounded-lg border-gray-300 text-sm font-mono uppercase dark:bg-gray-900 dark:border-gray-600 dark:text-gray-100 focus:border-red-500 focus:ring-red-500">
                        <span v-if="emergencyErrors.id_card_number" class="mt-1 block text-xs text-red-600">{{ emergencyErrors.id_card_number }}</span>
                    </label>
                    <label class="block text-sm text-gray-700 dark:text-gray-300 sm:col-span-2">Registracija vozila <span class="text-gray-400">(opcionalno)</span>
                        <input v-model="emergencyForm.vehicle_registration" type="text" maxlength="30" placeholder="ako ulazi vozilom" class="mt-1 w-full rounded-lg border-gray-300 text-sm font-mono uppercase dark:bg-gray-900 dark:border-gray-600 dark:text-gray-100 focus:border-red-500 focus:ring-red-500">
                        <span v-if="emergencyErrors.vehicle_registration" class="mt-1 block text-xs text-red-600">{{ emergencyErrors.vehicle_registration }}</span>
                    </label>
                    <label class="block text-sm text-gray-700 dark:text-gray-300 sm:col-span-2">Razlog hitnog ulaza
                        <textarea v-model="emergencyForm.reason" rows="3" maxlength="2000" required placeholder="npr. hitna intervencija, kvar…" class="mt-1 w-full rounded-lg border-gray-300 text-sm dark:bg-gray-900 dark:border-gray-600 dark:text-gray-100 focus:border-red-500 focus:ring-red-500"></textarea>
                        <span v-if="emergencyErrors.reason" class="mt-1 block text-xs text-red-600">{{ emergencyErrors.reason }}</span>
                    </label>
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-lg px-4 py-2 text-sm text-gray-600 ring-1 ring-gray-200 hover:bg-gray-50 dark:text-gray-300 dark:ring-gray-600 dark:hover:bg-gray-700" @click="emergencyOpen = false">Odustani</button>
                    <button type="submit" :disabled="emergencySaving" class="rounded-lg bg-red-600 px-4 py-2 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50">{{ emergencySaving ? 'Šaljem…' : 'Pošalji zahtjev' }}</button>
                </div>
            </form>
        </div>
    </div>
</template>
