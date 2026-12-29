<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed, ref, onMounted } from 'vue';

const page = usePage();
const userName = computed(() => page.props?.auth?.user?.name || '');
const userEmail = computed(() => page.props?.auth?.user?.email || '');
const showMenu = ref(false);
const wipNotice = ref('');
let wipNoticeTimer = null;

const redirect = ref('');

onMounted(() => {
    const params = new URLSearchParams(window.location.search);
    redirect.value = params.get('redirect') || '';
});

const showWipNotice = () => {
    wipNotice.value = 'Izrada u toku';
    if (wipNoticeTimer) clearTimeout(wipNoticeTimer);
    wipNoticeTimer = setTimeout(() => {
        wipNotice.value = '';
    }, 4000);
};

// SVG ikone za sektore
const baseSectors = [
    {
        name: 'Pravna služba',
        description: 'Pravna služba upravlja odnosima s zaposlenicima.',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5.121 17.804A13.937 13.937 0 0112 15c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>`,
        link: '/sector/hr'
    },
    {
        name: 'IT služba',
        description: 'IT služba održava svu tehničku infrastrukturu.',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2a4 4 0 014-4h3m4 4v2a4 4 0 01-4 4H7a4 4 0 01-4-4v-2a4 4 0 004-4h3m4-4V7a4 4 0 00-4-4H7a4 4 0 00-4 4v2a4 4 0 004 4h3" /></svg>`,
        wip: true,
    },
    {
        name: 'Finansije',
        description: 'Finansije se bave budžetiranjem i računovodstvom kompanije.',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-yellow-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 1.343-3 3s1.343 3 3 3 3-1.343 3-3-1.343-3-3-3zm0 0V4m0 4v4m0 4v4" /></svg>`,
        wip: true,
    },
    {
        name: 'PPZ i ZNR',
        description: 'PPZ i ZNR sektor brine o zaštiti na radu i protivpožarnoj sigurnosti.',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-yellow-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 1.343-3 3s1.343 3 3 3 3-1.343 3-3-1.343-3-3-3zm0 0V4m0 4v4m0 4v4" /></svg>`,
        link: '/ppz/dashboard'
    },
    {
        name: 'Procjena rizika',
        description: 'Godišnja procjena rizika po odjelima.',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-rose-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m0 3.75h.008v.008H12v-.008zM10.34 3.94l-7.2 12.6A1.5 1.5 0 004.44 19.5h15.12a1.5 1.5 0 001.3-2.96l-7.2-12.6a1.5 1.5 0 00-2.32 0z" /></svg>`,
        link: '/rizici',
        rizici: true,
    },
    {
        name: 'Prodaja',
        description: 'Prodaja pokreće prihode kompanije i odnose s klijentima.',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-red-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 17v-2a4 4 0 014-4h10a4 4 0 014 4v2M16 7a4 4 0 11-8 0 4 4 0 018 0z" /></svg>`,
        link: '/prodaja/dashboard',
        route: '/prodaja/dashboard', // Dodano za eksplicitno rutiranje
    },
    {
        name: 'Proizvodnja',
        description: 'Proizvodnja nadgleda proizvodnju i operacije.',
        icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-purple-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2a4 4 0 014-4h3m4 4v2a4 4 0 01-4 4H7a4 4 0 01-4-4v-2a4 4 0 014-4h3" /></svg>`,
        wip: true,
    },
];

const kapijaSector = {
    name: 'Kapija',
    description: 'Pregled prijava, odjava i izlaznica na kapiji.',
    icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-teal-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z" /></svg>`,
    link: '/kapija'
};

const adminSector = {
    name: 'Admin panel',
    description: 'Pristup administraciji i sistemskim postavkama.',
    icon: `<svg xmlns="http://www.w3.org/2000/svg" class="h-10 w-10 text-indigo-600" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 1.343-3 3s1.343 3 3 3 3-1.343 3-3-1.343-3-3-3zm7.5 3a7.5 7.5 0 11-15 0 7.5 7.5 0 0115 0z" /></svg>`,
    link: '/admin'
};

// Kartica "Procjena rizika": prava računa server (page.props.rizici), ne auth.user.isadmin.
const riziciFlags = computed(() => page.props?.rizici ?? {});

const sectors = computed(() => [...baseSectors, kapijaSector, adminSector]
    .filter((sector) => !sector.rizici || riziciFlags.value.can_manage || riziciFlags.value.has_department_access)
    .map((sector) => (sector.rizici && !riziciFlags.value.can_manage
        ? { ...sector, description: 'Unos i pregled rizika za Vaš odjel.', link: '/rizici/odjel-unos' }
        : sector)));
</script>

<template>

    <Head title="Welcome" />
    <div class="min-h-screen flex flex-col bg-gray-50 text-black/50 dark:bg-black dark:text-white/50">
        <!-- Header with logo + quick user/admin controls -->
        <header class="w-full flex items-center justify-between px-6 py-4 bg-white dark:bg-gray-900 shadow">
            <div class="flex items-center">
                <img src="https://pobjeda.com/images/logo-blog.png" alt="Logo" class="h-16 w-auto" />
            </div>
            <div class="flex-1 flex flex-col items-center justify-center">
                <span class="text-xl font-bold text-black dark:text-white">Pobjeda-Rudet Connect</span>
                <span v-if="userName" class="text-xs text-gray-500 dark:text-gray-400">{{ userName }} ({{ userEmail }})</span>
            </div>
            <div class="relative">
                <button v-if="page.props?.auth?.user" @click="showMenu = !showMenu" class="inline-flex items-center gap-2 px-3 py-1.5 rounded bg-gray-100 dark:bg-gray-800 text-gray-800 dark:text-gray-100 text-sm hover:bg-gray-200 dark:hover:bg-gray-700 transition">
                    <span class="font-medium">{{ userName || 'Korisnik' }}</span>
                    <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 10.94l3.71-3.71a.75.75 0 111.06 1.06l-4.24 4.24a.75.75 0 01-1.06 0L5.21 8.29a.75.75 0 01.02-1.08z" clip-rule="evenodd"/></svg>
                </button>
                <div v-if="showMenu" class="absolute right-0 mt-2 w-56 bg-white dark:bg-gray-900 border border-gray-200 dark:border-gray-700 rounded shadow-md py-2 z-50">
                    <div class="px-4 pb-2 text-xs text-gray-500 dark:text-gray-400">{{ userEmail }}</div>
                    <Link :href="route('profile.edit')" class="block px-4 py-2 text-sm text-gray-800 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-800">Profil</Link>
                    <div class="border-t border-gray-200 dark:border-gray-700 my-1"></div>
                    <Link :href="route('logout')" method="post" as="button" class="block w-full text-left px-4 py-2 text-sm text-gray-800 dark:text-gray-100 hover:bg-gray-100 dark:hover:bg-gray-800">Odjava</Link>
                </div>
            </div>
        </header>
        <!-- Centered grid with sectors -->
       <main class="flex-1 flex flex-col items-center justify-center px-4 py-8">
    <div
        v-if="wipNotice"
        class="mb-6 w-full max-w-md rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-center text-sm font-medium text-amber-800"
        role="status"
    >
        {{ wipNotice }}
    </div>
    <div class="grid gap-8 lg:grid-cols-3 md:grid-cols-2 sm:grid-cols-1">
        <div v-for="sector in sectors" :key="sector.name"
            class="bg-white dark:bg-gray-900 rounded shadow p-8 flex flex-col items-center hover:shadow-lg transition">
            <Link v-if="!sector.wip" :href="sector.link" class="flex flex-col items-center group">
                <span v-html="sector.icon"></span>
                <span class="mt-4 text-lg font-semibold group-hover:text-[#FF2D20] transition">{{ sector.name }}</span>
                <span class="mt-2 text-sm text-gray-500 dark:text-gray-400 text-center">{{ sector.description }}</span>
            </Link>
            <button
                v-else
                type="button"
                class="flex flex-col items-center group"
                @click="showWipNotice"
            >
                <span v-html="sector.icon"></span>
                <span class="mt-4 text-lg font-semibold group-hover:text-[#FF2D20] transition">{{ sector.name }}</span>
                <span class="mt-2 text-sm text-gray-500 dark:text-gray-400 text-center">{{ sector.description }}</span>
            </button>
        </div>
    </div>
</main>
    </div>
</template>
