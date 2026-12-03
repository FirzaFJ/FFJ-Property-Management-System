<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '../../stores/authStore';
import {
  LayoutDashboard,
  Receipt,
  Wrench,
  LogOut,
  ChevronLeft,
  ChevronRight,
  Menu,
} from 'lucide-vue-next';

const router = useRouter();
const authStore = useAuthStore();
const isCollapsed = ref(false);
const isMobileOpen = ref(false);

const toggleSidebar = () => {
  isCollapsed.value = !isCollapsed.value;
};

const handleLogout = async () => {
  await authStore.logout();
  router.replace({ name: 'login' });
};
</script>

<template>
  <div class="flex h-screen bg-slate-100 font-sans overflow-hidden">
    <!-- Backdrop Mobile -->
    <div
      v-if="isMobileOpen"
      @click="isMobileOpen = false"
      class="fixed inset-0 bg-slate-950/50 z-40 md:hidden backdrop-blur-sm"
    ></div>

    <!-- Sidebar Tenant -->
    <aside
      :class="[
        'bg-slate-900 text-white flex flex-col justify-between shadow-xl transition-all duration-300 fixed md:relative inset-y-0 left-0 z-50',
        isMobileOpen ? 'translate-x-0' : '-translate-x-full md:translate-x-0',
        isCollapsed ? 'md:w-20' : 'md:w-64',
        'w-64'
      ]"
    >
      <div class="flex flex-col h-full overflow-y-auto">
        <!-- Header Sidebar -->
        <div class="p-4 border-b border-slate-800 flex items-center justify-between">
          <div v-if="!isCollapsed || isMobileOpen" class="flex items-center gap-3 overflow-hidden">
            <div class="w-8 h-8 bg-emerald-600 rounded-lg flex items-center justify-center font-bold text-white text-lg shrink-0">
              T
            </div>
            <div>
              <h1 class="font-bold text-sm leading-none truncate">Portal Penyewa</h1>
              <span class="text-[10px] text-slate-400">Tenant Panel</span>
            </div>
          </div>
          <button @click="toggleSidebar" class="hidden md:flex p-1.5 rounded-lg bg-slate-800 text-slate-400 hover:text-white">
            <component :is="isCollapsed ? ChevronRight : ChevronLeft" class="w-4 h-4" />
          </button>
        </div>

        <!-- Menu Navigasi Tenant -->
        <nav class="mt-4 px-3 space-y-1.5" @click="isMobileOpen = false">
          <router-link
            to="/tenant/dashboard"
            active-class="bg-emerald-600 text-white shadow-md"
            class="flex items-center gap-3 px-3 py-3 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
          >
            <LayoutDashboard class="w-5 h-5 shrink-0" />
            <span v-if="!isCollapsed || isMobileOpen">Beranda / Kamar</span>
          </router-link>

          <router-link
            to="/tenant/invoices"
            active-class="bg-emerald-600 text-white shadow-md"
            class="flex items-center gap-3 px-3 py-3 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
          >
            <Receipt class="w-5 h-5 shrink-0" />
            <span v-if="!isCollapsed || isMobileOpen">Tagihan & Pembayaran</span>
          </router-link>

          <router-link
            to="/tenant/maintenance"
            active-class="bg-emerald-600 text-white shadow-md"
            class="flex items-center gap-3 px-3 py-3 text-sm font-semibold rounded-xl text-slate-400 hover:bg-slate-800 hover:text-white transition"
          >
            <Wrench class="w-5 h-5 shrink-0" />
            <span v-if="!isCollapsed || isMobileOpen">Lapor Perbaikan</span>
          </router-link>
        </nav>
      </div>

      <!-- Logout -->
      <div class="p-3 border-t border-slate-800">
        <button
          @click="handleLogout"
          class="w-full flex items-center justify-center gap-2 px-3 py-2.5 text-xs font-bold text-rose-400 bg-rose-500/10 hover:bg-rose-500 hover:text-white rounded-xl transition"
        >
          <LogOut class="w-4 h-4 shrink-0" />
          <span v-if="!isCollapsed || isMobileOpen">Keluar</span>
        </button>
      </div>
    </aside>

    <!-- Main Content -->
    <div class="flex-1 flex flex-col h-screen overflow-hidden w-full min-w-0">
      <header class="bg-white border-b border-slate-200 p-4 flex items-center justify-between md:hidden shrink-0 shadow-sm">
        <button @click="isMobileOpen = !isMobileOpen" class="p-2 rounded-xl bg-slate-100 text-slate-700">
          <Menu class="w-5 h-5" />
        </button>
        <span class="font-bold text-slate-800 text-sm">Portal Penyewa</span>
      </header>
      <main class="flex-1 min-w-0 overflow-y-auto p-4 sm:p-6 lg:p-8">
        <router-view />
      </main>
    </div>
  </div>
</template>
