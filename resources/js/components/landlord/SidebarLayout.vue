<script setup>
import { ref, onMounted } from 'vue';
import api from '../../api/axios';
import {
  LayoutDashboard,
  Building2,
  Receipt,
  Users,
  Wrench,
  ChartNoAxesCombined,
  LogOut,
  ChevronLeft,
  ChevronRight,
  Menu,
  X,
  Settings
} from 'lucide-vue-next';

const isCollapsed = ref(false);
const isMobileOpen = ref(false);

// State untuk data profil landlord / perusahaan
const companyName = ref('PropertyManager');
const companyLogo = ref(null);

const toggleSidebar = () => {
  isCollapsed.value = !isCollapsed.value;
};

const toggleMobileSidebar = () => {
  isMobileOpen.value = !isMobileOpen.value;
};

const fetchLandlordProfile = async () => {
  try {
    const { data } = await api.get('/settings');
    if (data && data.data) {
      if (data.data.company_name) {
        companyName.value = data.data.company_name;
      }
      if (data.data.logo_path) {
        companyLogo.value = data.data.logo_path.startsWith('http')
          ? data.data.logo_path
          : `/storage/${data.data.logo_path}`;
      }
    }
  } catch (error) {
    console.error('Gagal memuat profil sidebar:', error);
  }
};

const handleLogout = () => {
  localStorage.removeItem('token');
  window.location.href = '/';
};

onMounted(() => {
  fetchLandlordProfile();
});
</script>

<template>
  <div class="flex h-screen bg-slate-100 font-sans overflow-hidden">
    <!-- Backdrop untuk Mobile saat Sidebar Terbuka -->
    <div
      v-if="isMobileOpen"
      @click="isMobileOpen = false"
      class="fixed inset-0 bg-slate-950/50 z-40 md:hidden backdrop-blur-sm transition-opacity"
    ></div>

    <!-- Sidebar (Drawer Mobile, Collapsible Desktop) -->
    <aside
      :class="[
        'bg-slate-900 text-white flex flex-col justify-between shadow-xl transition-all duration-300 fixed md:relative inset-y-0 left-0 z-50',
        isMobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
        isCollapsed ? 'md:w-20' : 'md:w-64',
        'w-64'
      ]"
    >
      <div class="flex flex-col h-full overflow-y-auto [&::-webkit-scrollbar]:hidden [-ms-overflow-style:none] [scrollbar-width:none]">
        <!-- Header Sidebar -->
        <div
          :class="[
            'p-4 border-b border-slate-800 flex items-center transition-all sticky top-0 bg-slate-900 z-10',
            isCollapsed && !isMobileOpen ? 'flex-col gap-2.5 justify-center' : 'justify-between'
          ]"
        >
          <!-- Logo & Title (Saat Expanded / Mobile) -->
          <div v-if="!isCollapsed || isMobileOpen" class="flex items-center gap-3 overflow-hidden">
            <div class="w-8 h-8 bg-blue-600 rounded-lg flex items-center justify-center font-bold text-white text-lg shrink-0 overflow-hidden shadow-sm">
              <img v-if="companyLogo" :src="companyLogo" alt="Logo" class="w-full h-full object-cover" />
              <span v-else>P</span>
            </div>
            <div class="overflow-hidden">
              <h1 class="font-bold text-sm leading-none truncate" :title="companyName">{{ companyName }}</h1>
              <span class="text-[10px] text-slate-400">Landlord Panel</span>
            </div>
          </div>

          <!-- Logo Saja (Saat Collapsed di Desktop) -->
          <div v-else class="w-8 h-8 bg-blue-600 rounded-lg hidden md:flex items-center justify-center font-bold text-white text-lg shadow-md shrink-0 overflow-hidden" :title="companyName">
            <img v-if="companyLogo" :src="companyLogo" alt="Logo" class="w-full h-full object-cover" />
            <span v-else>P</span>
          </div>

          <!-- Tombol Tutup Mobile (X) -->
          <button
            @click="isMobileOpen = false"
            class="p-1.5 rounded-lg bg-slate-800 text-slate-400 hover:text-white md:hidden"
          >
            <X class="w-4 h-4" />
          </button>

          <!-- Tombol Toggle Sidebar -->
          <button
            @click="toggleSidebar"
            class="hidden md:flex p-1.5 rounded-lg bg-slate-800 text-slate-400 hover:text-white hover:bg-slate-700 transition items-center justify-center shadow-sm cursor-pointer"
            :title="isCollapsed ? 'Buka Sidebar' : 'Tutup Sidebar'"
          >
            <component :is="isCollapsed ? ChevronRight : ChevronLeft" class="w-4 h-4" />
          </button>
        </div>

        <!-- Navigation Menu dengan Pengelompokan -->
        <nav class="mt-4 px-3 space-y-5" @click="isMobileOpen = false">

          <!-- KELOMPOK 1: RINGKASAN -->
          <div class="space-y-1">
            <p v-if="!isCollapsed || isMobileOpen" class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500">
              Ringkasan
            </p>
            <div v-else class="h-px bg-slate-800 mx-2 my-2"></div>

            <router-link
              to="/dashboard"
              active-class="bg-blue-600 text-white shadow-md"
              class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
              :class="{ 'justify-center': isCollapsed && !isMobileOpen }"
              :title="isCollapsed ? 'Dashboard' : ''"
            >
              <LayoutDashboard class="w-5 h-5 shrink-0" />
              <span v-if="!isCollapsed || isMobileOpen" class="truncate">Dashboard</span>
            </router-link>
          </div>

          <!-- KELOMPOK 2: MANAJEMEN DATA -->
          <div class="space-y-1">
            <p v-if="!isCollapsed || isMobileOpen" class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500">
              Manajemen Properti
            </p>
            <div v-else class="h-px bg-slate-800 mx-2 my-2"></div>

            <router-link
              to="/properties"
              active-class="bg-blue-600 text-white shadow-md"
              class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
              :class="{ 'justify-center': isCollapsed && !isMobileOpen }"
              :title="isCollapsed ? 'Kelola Properti & Unit' : ''"
            >
              <Building2 class="w-5 h-5 shrink-0" />
              <span v-if="!isCollapsed || isMobileOpen" class="truncate">Properti & Unit</span>
            </router-link>

            <router-link
              to="/tenants"
              active-class="bg-blue-600 text-white shadow-md"
              class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
              :class="{ 'justify-center': isCollapsed && !isMobileOpen }"
              :title="isCollapsed ? 'Daftar Penyewa' : ''"
            >
              <Users class="w-5 h-5 shrink-0" />
              <span v-if="!isCollapsed || isMobileOpen" class="truncate">Daftar Penyewa</span>
            </router-link>
          </div>

          <!-- KELOMPOK 3: OPERASIONAL -->
          <div class="space-y-1">
            <p v-if="!isCollapsed || isMobileOpen" class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500">
              Finansial & Operasional
            </p>
            <div v-else class="h-px bg-slate-800 mx-2 my-2"></div>

            <router-link
              to="/invoices"
              active-class="bg-blue-600 text-white shadow-md"
              class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
              :class="{ 'justify-center': isCollapsed && !isMobileOpen }"
              :title="isCollapsed ? 'Tagihan & Pembayaran' : ''"
            >
              <Receipt class="w-5 h-5 shrink-0" />
              <span v-if="!isCollapsed || isMobileOpen" class="truncate">Tagihan & Invoice</span>
            </router-link>

            <router-link
              to="/reports"
              active-class="bg-blue-600 text-white shadow-md"
              class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
              :class="{ 'justify-center': isCollapsed && !isMobileOpen }"
              :title="isCollapsed ? 'Laporan Keuangan' : ''"
            >
              <ChartNoAxesCombined class="w-5 h-5 shrink-0" />
              <span v-if="!isCollapsed || isMobileOpen" class="truncate">Laporan</span>
            </router-link>

            <router-link
              to="/maintenance"
              active-class="bg-blue-600 text-white shadow-md"
              class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
              :class="{ 'justify-center': isCollapsed && !isMobileOpen }"
              :title="isCollapsed ? 'Perbaikan & Maintenance' : ''"
            >
              <Wrench class="w-5 h-5 shrink-0" />
              <span v-if="!isCollapsed || isMobileOpen" class="truncate">Perbaikan</span>
            </router-link>
          </div>

          <!-- KELOMPOK 4: SISTEM & KONFIGURASI -->
          <div class="space-y-1 pt-2">
            <p v-if="!isCollapsed || isMobileOpen" class="px-3 text-[10px] font-bold uppercase tracking-wider text-slate-500">
              Pengaturan
            </p>
            <div v-else class="h-px bg-slate-800 mx-2 my-2"></div>

            <router-link
              to="/settings"
              active-class="bg-blue-600 text-white shadow-md"
              class="flex items-center gap-3 px-3 py-2.5 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
              :class="{ 'justify-center': isCollapsed && !isMobileOpen }"
              :title="isCollapsed ? 'Pengaturan Akun' : ''"
            >
              <Settings class="w-5 h-5 shrink-0" />
              <span v-if="!isCollapsed || isMobileOpen" class="truncate">Pengaturan Akun</span>
            </router-link>
          </div>

        </nav>
      </div>

      <!-- Footer / Logout -->
      <div class="p-3 border-t border-slate-800 bg-slate-900 sticky bottom-0">
        <button
          @click="handleLogout"
          class="w-full flex items-center justify-center gap-2 px-3 py-2.5 text-xs font-bold text-rose-400 bg-rose-500/10 hover:bg-rose-500 hover:text-white rounded-xl transition cursor-pointer"
          :title="isCollapsed ? 'Keluar' : ''"
        >
          <LogOut class="w-4 h-4 shrink-0" />
          <span v-if="!isCollapsed || isMobileOpen">Keluar Aplikasi</span>
        </button>
      </div>
    </aside>

    <!-- Main Content Wrapper -->
    <div class="flex-1 flex flex-col h-screen overflow-hidden w-full">
      <!-- Mobile Top Bar -->
      <header class="bg-white border-b border-slate-200 p-4 flex items-center justify-between md:hidden shrink-0 shadow-sm">
        <div class="flex items-center gap-3">
          <button
            @click="toggleMobileSidebar"
            class="p-2 rounded-xl bg-slate-100 text-slate-700 hover:bg-slate-200 transition"
          >
            <Menu class="w-5 h-5" />
          </button>
          <span class="font-bold text-slate-800 text-sm truncate max-w-[200px]">{{ companyName }}</span>
        </div>
        <div class="w-8 h-8 bg-blue-600 rounded-lg flex items-center justify-center font-bold text-white text-sm overflow-hidden shadow-sm">
          <img v-if="companyLogo" :src="companyLogo" alt="Logo" class="w-full h-full object-cover" />
          <span v-else>P</span>
        </div>
      </header>

      <!-- Main Scrollable Content -->
      <main class="flex-1 overflow-y-auto p-4 md:p-8">
        <router-view />
      </main>
    </div>
  </div>
</template>
