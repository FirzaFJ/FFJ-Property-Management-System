<script setup>
import { ref, onMounted, computed } from 'vue';
import api from '../../api/axios';
import {
  Building2,
  DoorOpen,
  Users,
  Wallet,
  Clock,
  AlertCircle,
  ArrowUpRight
} from 'lucide-vue-next';
import { getCalendarDayDifference, getIndonesiaDateString } from '../../utils/date';

const stats = ref({
  totalProperties: 0,
  totalUnits: 0,
  occupiedUnits: 0,
  totalRevenue: 0,      // Pemasukan (PAID)
  unpaidRevenue: 0,     // Belum Dibayar (UNPAID / PENDING)
  overdueRevenue: 0,    // Tunggakan (UNPAID & Overdue)
});

const loading = ref(true);

// Hitung persentase okupansi
const occupancyRate = computed(() => {
  if (stats.value.totalUnits === 0) return 0;
  return Math.round((stats.value.occupiedUnits / stats.value.totalUnits) * 100);
});

const fetchDashboardStats = async () => {
  try {
    const [propRes, invRes] = await Promise.all([
      api.get('/properties'),
      api.get('/invoices')
    ]);

    const properties = propRes.data.data || [];
    const invoices = invRes.data.data || [];

    let unitsCount = 0;
    let occupiedCount = 0;

    properties.forEach(p => {
      if (p.units) {
        unitsCount += p.units.length;
        occupiedCount += p.units.filter(u => u.status === 'occupied').length;
      }
    });

    const today = getIndonesiaDateString();

    // Hitung Keuangan dari Invoices
    let revenue = 0;
    let unpaid = 0;
    let overdue = 0;

    invoices.forEach(inv => {
      const amount = Number(inv.amount || 0) + Number(inv.penalty_amount || 0);
      if (inv.status === 'PAID' || inv.status === 'COMPLETE') {
        revenue += amount;
      } else if (inv.status === 'UNPAID' || inv.status === 'PENDING') {
        unpaid += amount;
        // Cek jika sudah lewat jatuh tempo
        if (getCalendarDayDifference(inv.due_date, today) > 0) {
          overdue += amount;
        }
      }
    });

    stats.value = {
      totalProperties: properties.length,
      totalUnits: unitsCount,
      occupiedUnits: occupiedCount,
      totalRevenue: revenue,
      unpaidRevenue: unpaid,
      overdueRevenue: overdue,
    };
  } catch (err) {
    console.error('Gagal memuat statistik dashboard:', err);
  } finally {
    loading.value = false;
  }
};

onMounted(() => {
  fetchDashboardStats();
});
</script>

<template>
  <div class="space-y-6">
    <div>
      <h1 class="text-2xl font-bold text-slate-800">Dashboard Overview</h1>
      <p class="text-xs text-slate-500">Ringkasan statistik properti, okupansi kamar, dan laporan keuangan.</p>
    </div>

    <!-- Grid Kartu Statistik Utama -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <!-- 1. Terisi / Total -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
          <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Terisi / Total</p>
          <h3 class="text-xl font-extrabold text-slate-800 mt-1">
            {{ stats.occupiedUnits }}/{{ stats.totalUnits }}
            <span class="text-xs font-semibold text-emerald-600 bg-emerald-50 px-2 py-0.5 rounded-md ml-1">
              ({{ occupancyRate }}%)
            </span>
          </h3>
        </div>
        <div class="w-12 h-12 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center shrink-0">
          <Users class="w-6 h-6" />
        </div>
      </div>

      <!-- 2. Pemasukan (Paid) -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
          <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Pemasukan</p>
          <h3 class="text-xl font-extrabold text-slate-800 mt-1">
            Rp {{ stats.totalRevenue.toLocaleString('id-ID') }}
          </h3>
        </div>
        <div class="w-12 h-12 bg-emerald-50 text-emerald-600 rounded-xl flex items-center justify-center shrink-0">
          <Wallet class="w-6 h-6" />
        </div>
      </div>

      <!-- 3. Belum Dibayar -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
          <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Belum Dibayar</p>
          <h3 class="text-xl font-extrabold text-amber-600 mt-1">
            Rp {{ stats.unpaidRevenue.toLocaleString('id-ID') }}
          </h3>
        </div>
        <div class="w-12 h-12 bg-amber-50 text-amber-600 rounded-xl flex items-center justify-center shrink-0">
          <Clock class="w-6 h-6" />
        </div>
      </div>

      <!-- 4. Tunggakan (Overdue) -->
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div>
          <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Tunggakan</p>
          <h3 class="text-xl font-extrabold text-rose-600 mt-1">
            Rp {{ stats.overdueRevenue.toLocaleString('id-ID') }}
          </h3>
        </div>
        <div class="w-12 h-12 bg-rose-50 text-rose-600 rounded-xl flex items-center justify-center shrink-0">
          <AlertCircle class="w-6 h-6" />
        </div>
      </div>
    </div>

    <!-- Ringkasan Jumlah Properti & Unit -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div class="flex items-center gap-4">
          <div class="w-12 h-12 bg-indigo-50 text-indigo-600 rounded-xl flex items-center justify-center shrink-0">
            <Building2 class="w-6 h-6" />
          </div>
          <div>
            <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Properti</p>
            <h3 class="text-xl font-extrabold text-slate-800">{{ stats.totalProperties }} Properti</h3>
          </div>
        </div>
        <router-link to="/properties" class="p-2 text-slate-400 hover:text-blue-600 transition">
          <ArrowUpRight class="w-5 h-5" />
        </router-link>
      </div>

      <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center justify-between">
        <div class="flex items-center gap-4">
          <div class="w-12 h-12 bg-sky-50 text-sky-600 rounded-xl flex items-center justify-center shrink-0">
            <DoorOpen class="w-6 h-6" />
          </div>
          <div>
            <p class="text-xs font-bold text-slate-400 uppercase tracking-wider">Total Unit Kamar</p>
            <h3 class="text-xl font-extrabold text-slate-800">{{ stats.totalUnits }} Unit</h3>
          </div>
        </div>
        <router-link to="/properties" class="p-2 text-slate-400 hover:text-blue-600 transition">
          <ArrowUpRight class="w-5 h-5" />
        </router-link>
      </div>
    </div>

    <!-- Banner Informasi Tambahan -->
    <div class="bg-gradient-to-r from-blue-600 to-indigo-700 rounded-2xl p-6 text-white shadow-lg flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
      <div>
        <h2 class="text-lg font-bold">Kelola Properti & Pembayaran dengan Mudah</h2>
        <p class="text-xs text-blue-100 mt-1">Gunakan menu navigasi untuk memantau kamar kosong, menambah unit baru, atau memeriksa status tagihan Midtrans.</p>
      </div>
      <router-link to="/properties" class="px-5 py-2.5 bg-white text-blue-600 font-bold text-xs rounded-xl shadow hover:bg-blue-50 transition shrink-0">
        Kelola Sekarang 🚀
      </router-link>
    </div>
  </div>
</template>
