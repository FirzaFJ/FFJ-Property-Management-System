<script setup>
import { ref, onMounted } from 'vue';
import { useRouter } from 'vue-router';
import api from '../../api/axios';
import { Building2, Calendar, Receipt, Wrench, AlertCircle, CheckCircle, ArrowRight, Clock, CreditCard } from 'lucide-vue-next';
import { formatIndonesianDate, getCalendarDayDifference, getIndonesiaDateString } from '../../utils/date';

const router = useRouter();
const dashboard = ref(null);
const loading = ref(true);
const loadError = ref('');

const getLeaseDaysRemaining = (lease) => getCalendarDayDifference(
  getIndonesiaDateString(),
  lease?.end_date
);

const getPaymentStatusLabel = (status) => {
  const labels = {
    settlement: 'Berhasil',
    capture: 'Berhasil',
    pending: 'Menunggu pembayaran',
    deny: 'Ditolak',
    expire: 'Kedaluwarsa',
    cancel: 'Dibatalkan',
    cancelled: 'Dibatalkan',
    refund: 'Dikembalikan',
    partial_refund: 'Dikembalikan sebagian',
    reversed: 'Dibatalkan',
  };

  return labels[status] || status || 'Status tidak tersedia';
};

const getPaymentStatusClass = (status) => {
  if (['settlement', 'capture'].includes(status)) {
    return 'bg-emerald-100 text-emerald-800 border-emerald-200';
  }
  if (status === 'pending') {
    return 'bg-amber-100 text-amber-800 border-amber-200';
  }
  return 'bg-slate-100 text-slate-700 border-slate-200';
};

const fetchDashboard = async () => {
  loading.value = true;
  loadError.value = '';
  try {
    const { data } = await api.get('/tenant/dashboard');
    dashboard.value = data.data;
  } catch (error) {
    console.error('Gagal memuat dashboard penyewa:', error);
    loadError.value = error.response?.data?.message || 'Dashboard gagal dimuat. Periksa koneksi lalu coba lagi.';
  } finally {
    loading.value = false;
  }
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'Open':
      return 'bg-amber-100 text-amber-800 border-amber-300';
    case 'In Progress':
      return 'bg-blue-100 text-blue-800 border-blue-300';
    case 'Resolved':
      return 'bg-emerald-100 text-emerald-800 border-emerald-300';
    default:
      return 'bg-slate-100 text-slate-700 border-slate-300';
  }
};

onMounted(() => {
  fetchDashboard();
});
</script>

<template>
  <div class="w-full space-y-6">
    <!-- Header Sambutan -->
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
      <div>
        <h1 class="text-xl font-bold text-slate-800">
          Selamat Datang, {{ dashboard?.tenant?.name || 'Penyewa' }} 👋
        </h1>
        <p class="text-xs text-slate-500 mt-0.5">Berikut adalah informasi kamar sewa dan status tagihan Anda saat ini.</p>
      </div>
      <div class="text-xs font-semibold px-3 py-1.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded-xl">
        Status Akun: Aktif
      </div>
    </div>

    <!-- Area Loading -->
    <div v-if="loading" class="text-center py-12 text-slate-400">
      Memuat informasi dashboard...
    </div>

    <div v-else-if="loadError" class="bg-rose-50 border border-rose-200 rounded-2xl p-6 text-center space-y-3">
      <AlertCircle class="w-10 h-10 text-rose-500 mx-auto" />
      <p class="text-sm text-rose-800">{{ loadError }}</p>
      <button @click="fetchDashboard" class="px-4 py-2 bg-rose-600 text-white rounded-lg text-xs font-semibold">
        Coba Lagi
      </button>
    </div>

    <template v-else>
      <!-- Jika Belum Ada Kontrak Aktif -->
      <div v-if="!dashboard?.active_lease" class="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
        <AlertCircle class="w-12 h-12 text-amber-500 mx-auto" />
        <h3 class="font-bold text-slate-800 text-base">Belum Ada Kamar yang Disewa</h3>
        <p class="text-xs text-slate-500 max-w-md mx-auto">Anda belum memiliki kontrak sewa aktif atau masa sewa Anda telah berakhir. Silakan hubungi pengelola (landlord) untuk informasi lebih lanjut.</p>
      </div>

      <!-- Jika Ada Kontrak Aktif -->
      <div v-else class="space-y-6">

        <!-- Grid Informasi Utama: Kamar & Tagihan Aktif -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

          <!-- Kotak Informasi Kamar / Properti (2 Kolom) -->
          <div class="md:col-span-2 bg-gradient-to-br from-slate-900 to-slate-800 text-white rounded-2xl p-6 shadow-md flex flex-col justify-between space-y-6">
            <div class="flex justify-between items-start">
              <div>
                <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-400 bg-emerald-950/60 px-2.5 py-1 rounded-lg border border-emerald-800/50">Kamar Aktif Saya</span>
                <h2 class="text-xl font-bold mt-2 flex items-center gap-2">
                  <Building2 class="w-6 h-6 text-emerald-400" /> Unit {{ dashboard.active_lease.unit?.unit_number }}
                </h2>
                <p class="text-xs text-slate-300 mt-1">{{ dashboard.active_lease.unit?.property?.name }}</p>
              </div>
              <div class="text-right">
                <span class="text-[11px] text-slate-400 block">Tipe Unit</span>
                <span class="text-xs font-bold uppercase bg-slate-800 px-2.5 py-1 rounded-md border border-slate-700">{{ dashboard.active_lease.unit?.type || 'Standar' }}</span>
              </div>
            </div>

            <div class="bg-slate-800/80 border border-slate-700/60 rounded-xl p-4 grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
              <div>
                <span class="text-slate-400 block text-[10px]">Alamat Properti</span>
                <span class="font-medium text-slate-200 mt-0.5 block">{{ dashboard.active_lease.unit?.property?.address || '-' }}</span>
              </div>
              <div>
                <span class="text-slate-400 block text-[10px]">Periode Kontrak Sewa</span>
                <span class="font-semibold text-emerald-400 mt-0.5 block">
                  {{ formatIndonesianDate(dashboard.active_lease.start_date) }} s/d {{ formatIndonesianDate(dashboard.active_lease.end_date) }}
                </span>
              </div>
            </div>

            <div class="flex items-start gap-3 rounded-xl border border-slate-700/60 bg-slate-800/80 p-4">
              <Calendar class="mt-0.5 h-5 w-5 shrink-0 text-emerald-400" />
              <div>
                <span class="block text-[10px] text-slate-400">Sisa masa sewa</span>
                <template v-if="getLeaseDaysRemaining(dashboard.active_lease) !== null">
                  <p
                    :class="[
                      'mt-1 text-sm font-bold',
                      getLeaseDaysRemaining(dashboard.active_lease) <= 30
                        ? 'text-amber-300'
                        : 'text-emerald-300'
                    ]"
                  >
                    <template v-if="getLeaseDaysRemaining(dashboard.active_lease) > 1">
                      {{ getLeaseDaysRemaining(dashboard.active_lease) }} hari lagi
                    </template>
                    <template v-else-if="getLeaseDaysRemaining(dashboard.active_lease) === 1">
                      Berakhir besok
                    </template>
                    <template v-else-if="getLeaseDaysRemaining(dashboard.active_lease) === 0">
                      Berakhir hari ini
                    </template>
                    <template v-else>
                      Masa sewa berakhir {{ Math.abs(getLeaseDaysRemaining(dashboard.active_lease)) }} hari lalu
                    </template>
                  </p>
                  <p v-if="getLeaseDaysRemaining(dashboard.active_lease) <= 30" class="mt-1 text-[11px] text-amber-200">
                    Hubungi pengelola untuk membahas perpanjangan atau proses check-out.
                  </p>
                </template>
                <p v-else class="mt-1 text-xs text-slate-300">Tanggal akhir sewa belum tersedia.</p>
              </div>
            </div>
          </div>

          <!-- Kotak Ringkasan Tagihan (1 Kolom) -->
          <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col justify-between">
            <div>
              <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400 flex items-center gap-1.5">
                <Receipt class="w-4 h-4 text-blue-600" /> Tagihan Belum Lunas
              </h3>

              <div v-if="dashboard.unpaid_invoices.length > 0" class="mt-4 space-y-3">
                <div v-for="inv in dashboard.unpaid_invoices" :key="inv.id" class="p-3 bg-rose-50 border border-rose-200 rounded-xl">
                  <div class="flex flex-col gap-1 text-xs sm:flex-row sm:items-center sm:justify-between">
                    <span class="font-mono font-bold text-rose-800">{{ inv.invoice_number }}</span>
                    <span class="text-[10px] text-rose-600 font-semibold">Jatuh Tempo: {{ formatIndonesianDate(inv.due_date) }}</span>
                  </div>
                  <div class="mt-2 font-bold text-slate-800 text-sm">
                    Rp {{ Number(Number(inv.amount) + Number(inv.penalty_amount || 0)).toLocaleString('id-ID') }}
                  </div>
                </div>
              </div>

              <div v-else class="text-center py-6 space-y-2">
                <CheckCircle class="w-10 h-10 text-emerald-500 mx-auto" />
                <p class="text-xs font-bold text-slate-700">Semua Tagihan Lunas!</p>
                <p class="text-[11px] text-slate-400">Terima kasih telah membayar tepat waktu.</p>
              </div>
            </div>

          </div>

        </div>

        <section class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <button
            type="button"
            @click="router.push('/tenant/invoices')"
            class="flex items-center justify-between gap-3 rounded-2xl bg-blue-600 p-4 text-left text-white shadow-sm transition hover:bg-blue-700"
          >
            <span class="flex items-center gap-3">
              <span class="rounded-xl bg-white/15 p-2"><CreditCard class="h-5 w-5" /></span>
              <span>
                <span class="block text-sm font-bold">Tagihan & Pembayaran</span>
                <span class="mt-0.5 block text-[11px] text-blue-100">Lihat tagihan atau lakukan pembayaran</span>
              </span>
            </span>
            <ArrowRight class="h-4 w-4 shrink-0" />
          </button>
          <button
            type="button"
            @click="router.push('/tenant/maintenance')"
            class="flex items-center justify-between gap-3 rounded-2xl border border-slate-200 bg-white p-4 text-left text-slate-800 shadow-sm transition hover:border-emerald-300 hover:bg-emerald-50"
          >
            <span class="flex items-center gap-3">
              <span class="rounded-xl bg-emerald-100 p-2 text-emerald-700"><Wrench class="h-5 w-5" /></span>
              <span>
                <span class="block text-sm font-bold">Lapor Perbaikan</span>
                <span class="mt-0.5 block text-[11px] text-slate-500">Buat atau pantau laporan kendala</span>
              </span>
            </span>
            <ArrowRight class="h-4 w-4 shrink-0 text-slate-400" />
          </button>
        </section>

        <div class="grid grid-cols-1 items-stretch gap-4 lg:grid-cols-2">
          <section class="min-w-0 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex items-center gap-2">
              <Receipt class="h-4 w-4 text-blue-600" />
              <h3 class="text-sm font-bold text-slate-800">Pembayaran Terakhir</h3>
            </div>
            <div v-if="dashboard.latest_payment" class="mt-4 flex min-h-32 flex-col justify-center gap-4">
              <div class="min-w-0">
                <p class="break-words text-xs font-semibold text-slate-800">
                  Invoice {{ dashboard.latest_payment.invoice?.invoice_number || '-' }}
                </p>
                <p class="mt-1 text-[11px] text-slate-500">
                  {{ dashboard.latest_payment.payment_type === 'cash' ? 'Tunai' : dashboard.latest_payment.payment_type }}
                  ·
                  {{ formatIndonesianDate(dashboard.latest_payment.paid_at || dashboard.latest_payment.created_at) }}
                </p>
              </div>
              <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-100 pt-3">
                <span :class="['rounded-full border px-2.5 py-1 text-[10px] font-bold', getPaymentStatusClass(dashboard.latest_payment.status)]">
                  {{ getPaymentStatusLabel(dashboard.latest_payment.status) }}
                </span>
                <span class="text-sm font-bold text-slate-900">
                  Rp {{ Number(dashboard.latest_payment.gross_amount || 0).toLocaleString('id-ID') }}
                </span>
              </div>
            </div>
            <p v-else class="mt-4 text-xs text-slate-500">
              Belum ada riwayat pembayaran.
            </p>
          </section>

          <!-- Bagian Tiket Perbaikan Terakhir -->
          <section class="min-w-0 space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
              <h3 class="flex items-center gap-2 text-sm font-bold text-slate-800">
                <Wrench class="h-4 w-4 shrink-0 text-blue-600" /> Status Laporan Perbaikan Terakhir
              </h3>
              <button
                @click="router.push('/tenant/maintenance')"
                class="self-start text-left text-xs font-bold text-blue-600 hover:underline sm:self-auto sm:text-right"
              >
                Lihat Semua / Buat Laporan →
              </button>
            </div>

            <div v-if="dashboard.maintenance_requests.length === 0" class="flex min-h-24 items-center justify-center py-5 text-center text-xs text-slate-400">
              Belum ada riwayat laporan kendala atau perbaikan fasilitas.
            </div>

            <div v-else class="space-y-2">
              <div
                v-for="item in dashboard.maintenance_requests"
                :key="item.id"
                class="flex flex-col items-start justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:flex-row sm:items-center"
              >
                <div class="min-w-0">
                  <h4 class="break-words text-xs font-bold text-slate-800">{{ item.title }}</h4>
                  <p class="mt-0.5 line-clamp-1 text-[11px] text-slate-500">{{ item.description }}</p>
                </div>
                <div class="flex shrink-0 items-center gap-3">
                  <span :class="['rounded-full border px-2.5 py-1 text-[10px] font-bold', getStatusBadge(item.status)]">
                    {{ item.status }}
                  </span>
                </div>
              </div>
            </div>
          </section>
        </div>

      </div>
    </template>
  </div>
</template>
