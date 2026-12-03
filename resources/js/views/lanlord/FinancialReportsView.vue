<script setup>
import { computed, onMounted, ref } from 'vue';
import api from '../../api/axios';
import {
  AlertCircle,
  Building2,
  CalendarDays,
  ChartNoAxesCombined,
  ChevronLeft,
  ChevronRight,
  Download,
  Receipt,
  Users,
  TrendingUp,
  Wallet,
  ArrowUpRight,
  Filter
} from 'lucide-vue-next';
import { showAlert } from '../../utils/swal';

const getToday = () => {
  const parts = new Intl.DateTimeFormat('en-CA', {
    timeZone: 'Asia/Jakarta',
    year: 'numeric',
    month: '2-digit',
    day: '2-digit',
  }).formatToParts(new Date());
  const dateParts = Object.fromEntries(parts.map(({ type, value }) => [type, value]));

  return `${dateParts.year}-${dateParts.month}-${dateParts.day}`;
};

const getDefaultStartDate = () => {
  const date = new Date(`${getToday()}T00:00:00Z`);
  date.setUTCDate(1);
  date.setUTCMonth(date.getUTCMonth() - 11);

  return date.toISOString().slice(0, 10);
};

const startDate = ref(getDefaultStartDate());
const endDate = ref(getToday());
const selectedPropertyId = ref('');
const report = ref(null);
const loading = ref(false);
const exporting = ref(false);
const loadError = ref('');

const filters = computed(() => ({
  start_date: startDate.value,
  end_date: endDate.value,
  ...(selectedPropertyId.value ? { property_id: selectedPropertyId.value } : {}),
}));

// Quick Presets Filter Tanggal
const setPresetRange = (type) => {
  const today = new Date(`${getToday()}T00:00:00Z`);
  let start = new Date(today);

  if (type === 'this_month') {
    start.setUTCDate(1);
  } else if (type === 'last_3_months') {
    start.setUTCMonth(start.getUTCMonth() - 3);
  } else if (type === 'this_year') {
    start.setUTCMonth(0, 1);
  }

  startDate.value = start.toISOString().slice(0, 10);
  endDate.value = getToday();
  fetchReport();
};

const fetchReport = async (page = 1) => {
  loading.value = true;
  loadError.value = '';

  try {
    const { data } = await api.get('/reports/financial', {
      params: { ...filters.value, page },
    });
    report.value = data.data;
  } catch (error) {
    console.error('Gagal memuat laporan keuangan:', error);
    loadError.value = error.response?.data?.message || 'Laporan gagal dimuat. Periksa filter atau koneksi lalu coba lagi.';
  } finally {
    loading.value = false;
  }
};

const exportReport = async () => {
  exporting.value = true;

  try {
    const response = await api.get('/reports/financial/export', {
      params: filters.value,
      responseType: 'blob',
    });
    const downloadUrl = URL.createObjectURL(response.data);
    const link = document.createElement('a');
    link.href = downloadUrl;
    link.download = `laporan-pemasukan-${startDate.value}-sampai-${endDate.value}.xls`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(downloadUrl);
  } catch (error) {
    console.error('Gagal mengunduh laporan keuangan:', error);
    showAlert('error', 'Gagal mengunduh', 'Laporan tidak dapat diunduh. Silakan coba lagi.');
  } finally {
    exporting.value = false;
  }
};

const formatCurrency = (amount) => `Rp ${Number(amount || 0).toLocaleString('id-ID')}`;

const formatDate = (dateString) => {
  if (!dateString) return '-';

  const date = new Date(`${dateString.slice(0, 10)}T00:00:00Z`);
  if (Number.isNaN(date.getTime())) return '-';

  return new Intl.DateTimeFormat('id-ID', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
    timeZone: 'UTC',
  }).format(date);
};

const formatMonth = (monthString) => {
  const date = new Date(`${monthString}-01T00:00:00Z`);

  return new Intl.DateTimeFormat('id-ID', {
    month: 'short',
    year: '2-digit',
    timeZone: 'UTC',
  }).format(date);
};

const chartMaximum = computed(() => Math.max(
  1,
  ...(report.value?.monthly || []).map((month) => Number(month.total))
));

const paymentStatusLabel = (status) => ({
  settlement: 'Berhasil',
  capture: 'Berhasil',
}[status] || status);

onMounted(() => fetchReport());
</script>

<template>
  <div class="w-full space-y-6 pb-12 font-sans">
    <!-- Header Utama -->
    <header class="flex flex-col gap-4 rounded-3xl border border-slate-100 bg-white p-6 shadow-sm sm:flex-row sm:items-center sm:justify-between">
      <div class="flex items-center gap-4">
        <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 shadow-inner">
          <ChartNoAxesCombined class="h-6 w-6" />
        </div>
        <div>
          <h1 class="text-xl font-extrabold tracking-tight text-slate-900">Laporan Keuangan</h1>
          <p class="text-xs text-slate-500 mt-0.5">Analisis arus kas masuk dan rekapitulasi transaksi real-time.</p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <button
          type="button"
          @click="exportReport"
          :disabled="exporting || loading || !report"
          class="inline-flex items-center justify-center gap-2 rounded-xl bg-slate-900 px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-50 cursor-pointer"
        >
          <Download class="h-4 w-4 text-slate-300" />
          {{ exporting ? 'Menyiapkan CSV...' : 'Ekspor Laporan CSV' }}
        </button>
      </div>
    </header>

    <!-- Toolbar Filter & Quick Presets (Diperbaiki agar grid tersusun rapi menyamping) -->
    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm space-y-4">
      <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3 pb-3 border-b border-slate-100">
        <div class="flex items-center gap-2 text-xs font-bold text-slate-700">
          <Filter class="h-4 w-4 text-blue-600" /> Filter & Rentang Waktu Laporan
        </div>
        <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
          <span class="text-slate-400 mr-1">Pintasan:</span>
          <button @click="setPresetRange('this_month')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-blue-50 hover:text-blue-600 text-slate-600 font-semibold transition cursor-pointer">Bulan Ini</button>
          <button @click="setPresetRange('last_3_months')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-blue-50 hover:text-blue-600 text-slate-600 font-semibold transition cursor-pointer">3 Bulan Terakhir</button>
          <button @click="setPresetRange('this_year')" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-blue-50 hover:text-blue-600 text-slate-600 font-semibold transition cursor-pointer">Tahun Ini</button>
        </div>
      </div>

      <!-- Grid 3 Kolom yang Proporsional & Rapi di Desktop -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <label class="block space-y-1.5 text-xs font-semibold text-slate-600">
          <span class="flex items-center gap-1.5"><CalendarDays class="h-4 w-4 text-blue-600" /> Dari Tanggal</span>
          <input
            v-model="startDate"
            type="date"
            :max="endDate"
            @change="fetchReport()"
            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2.5 text-xs font-medium text-slate-700 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </label>
        <label class="block space-y-1.5 text-xs font-semibold text-slate-600">
          <span class="flex items-center gap-1.5"><CalendarDays class="h-4 w-4 text-blue-600" /> Sampai Tanggal</span>
          <input
            v-model="endDate"
            type="date"
            :min="startDate"
            :max="getToday()"
            @change="fetchReport()"
            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2.5 text-xs font-medium text-slate-700 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
          />
        </label>
        <label class="block space-y-1.5 text-xs font-semibold text-slate-600">
          <span class="flex items-center gap-1.5"><Building2 class="h-4 w-4 text-blue-600" /> Filter Properti</span>
          <select
            v-model="selectedPropertyId"
            @change="fetchReport()"
            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2.5 text-xs font-medium text-slate-700 focus:bg-white focus:outline-none focus:ring-2 focus:ring-blue-500"
          >
            <option value="">Semua Properti (Gabungan)</option>
            <option v-for="property in report?.properties || []" :key="property.id" :value="String(property.id)">
              {{ property.name }}
            </option>
          </select>
        </label>
      </div>
    </section>

    <!-- Error State -->
    <div v-if="loadError && !report" class="space-y-3 rounded-2xl border border-rose-200 bg-rose-50 p-8 text-center shadow-sm">
      <AlertCircle class="mx-auto h-10 w-10 text-rose-500" />
      <p class="text-sm font-semibold text-rose-800">{{ loadError }}</p>
      <button @click="fetchReport()" class="rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white shadow hover:bg-rose-700 transition cursor-pointer">
        Coba Muat Ulang
      </button>
    </div>

    <!-- Data Tampil -->
    <template v-else-if="report">
      <p v-if="loadError" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-xs text-rose-700">
        {{ loadError }}
      </p>

      <!-- Stat Cards -->
      <section class="grid gap-4 sm:grid-cols-3">
        <article class="relative overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-br from-white to-emerald-50/30 p-6 shadow-sm">
          <div class="flex justify-between items-start">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Total Pemasukan</p>
              <p class="mt-3 break-words text-2xl font-extrabold text-emerald-700">{{ formatCurrency(report.summary.total) }}</p>
            </div>
            <div class="p-3 bg-emerald-100/80 rounded-xl text-emerald-600"><Wallet class="w-5 h-5" /></div>
          </div>
          <div class="mt-4 flex items-center gap-1 text-[11px] font-medium text-emerald-600">
            <TrendingUp class="w-3.5 h-3.5" /> Berdasarkan filter rentang tanggal aktif
          </div>
        </article>

        <article class="relative overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-br from-white to-blue-50/30 p-6 shadow-sm">
          <div class="flex justify-between items-start">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Transaksi Berhasil</p>
              <p class="mt-3 text-2xl font-extrabold text-slate-900">{{ report.summary.transaction_count }} <span class="text-xs font-normal text-slate-500">kali</span></p>
            </div>
            <div class="p-3 bg-blue-100/80 rounded-xl text-blue-600"><Receipt class="w-5 h-5" /></div>
          </div>
          <p class="mt-4 text-[11px] font-medium text-slate-500">Status Settlement & Capture tercatat</p>
        </article>

        <article class="relative overflow-hidden rounded-2xl border border-slate-200 bg-gradient-to-br from-white to-indigo-50/30 p-6 shadow-sm">
          <div class="flex justify-between items-start">
            <div>
              <p class="text-xs font-bold uppercase tracking-wider text-slate-400">Rata-rata Transaksi</p>
              <p class="mt-3 break-words text-2xl font-extrabold text-indigo-700">{{ formatCurrency(report.summary.average) }}</p>
            </div>
            <div class="p-3 bg-indigo-100/80 rounded-xl text-indigo-600"><ArrowUpRight class="w-5 h-5" /></div>
          </div>
          <p class="mt-4 text-[11px] font-medium text-slate-500">Nilai rata-rata dari total pembayaran</p>
        </article>
      </section>

      <!-- Chart Section: Pemasukan Bulanan -->
      <section class="rounded-3xl border border-slate-200 bg-white p-6 shadow-sm space-y-4">
        <div class="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h2 class="flex items-center gap-2 text-sm font-bold text-slate-800">
              <ChartNoAxesCombined class="h-4 w-4 text-blue-600" /> Grafik Tren Pemasukan Bulanan
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">Distribusi arus kas masuk per bulan berdasarkan tanggal settlement.</p>
          </div>
          <span class="inline-flex items-center px-2.5 py-1 rounded-lg bg-slate-100 text-[11px] font-semibold text-slate-600">
            {{ startDate }} s.d. {{ endDate }}
          </span>
        </div>

        <div v-if="loading" class="py-16 text-center text-xs text-slate-400">Memuat grafik statistik...</div>
        <div v-else-if="report.monthly.length === 0" class="py-16 text-center text-xs text-slate-400">
          Tidak ada data pemasukan bulanan untuk periode ini.
        </div>

        <div v-else class="mt-6 overflow-x-auto pb-4 pt-2">
          <div class="flex h-72 min-w-full items-end gap-3 px-2" :style="{ minWidth: `${Math.max(768, report.monthly.length * 80)}px` }">
            <div
              v-for="month in report.monthly"
              :key="month.month"
              class="group relative flex h-full min-w-0 flex-1 flex-col items-center justify-end gap-2"
            >
              <span class="max-w-full truncate text-center text-[10px] font-bold text-slate-700">
                {{ month.total ? formatCurrency(month.total) : 'Rp 0' }}
              </span>

              <div class="flex h-44 w-full items-end justify-center rounded-2xl bg-slate-50 p-1.5 border border-slate-100 shadow-inner">
                <div
                  class="w-12 max-w-full rounded-xl bg-gradient-to-t from-blue-600 to-indigo-500 shadow-md transition-all duration-300 group-hover:from-blue-700 group-hover:to-indigo-600 flex flex-col items-center justify-start pt-1.5 text-[9px] font-bold text-black overflow-hidden"
                  :style="{ height: month.total ? `${Math.max(12, (Number(month.total) / chartMaximum) * 100)}%` : '8px' }"
                >
                  <span v-if="Number(month.total) > 0" class="rotate-[-90deg] sm:rotate-0 truncate text-[9px] opacity-90">{{ month.transaction_count }}trs</span>
                </div>
              </div>

              <div class="text-center pt-1">
                <span class="block whitespace-nowrap text-xs font-bold text-slate-800">{{ formatMonth(month.month) }}</span>
                <span class="block text-[10px] text-slate-400">({{ month.transaction_count }} Transaksi)</span>
              </div>
            </div>
          </div>
        </div>
      </section>

      <!-- Table Section: Rincian Transaksi (Dipastikan tampil di Desktop & Mobile tanpa konflik) -->
      <section class="overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-sm">
        <div class="flex flex-col gap-2 border-b border-slate-100 p-6 sm:flex-row sm:items-center sm:justify-between">
          <div>
            <h2 class="flex items-center gap-2 text-sm font-bold text-slate-800">
              <Receipt class="h-4 w-4 text-blue-600" /> Log Rincian Transaksi
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">Daftar riwayat pembayaran sukses yang terverifikasi.</p>
          </div>
          <span class="rounded-full bg-blue-50 px-3 py-1 text-xs font-bold text-blue-700">
            Total: {{ report.payments.total }} transaksi (Halaman {{ report.payments.current_page }} dari {{ report.payments.last_page }})
          </span>
        </div>

        <div v-if="loading" class="p-12 text-center text-xs text-slate-400">Memuat rincian transaksi...</div>

        <div v-else-if="report.payments.data.length === 0" class="p-16 text-center">
          <Users class="mx-auto h-10 w-10 text-slate-300" />
          <p class="mt-2 text-xs font-semibold text-slate-600">Belum ada transaksi berhasil.</p>
          <p class="text-[11px] text-slate-400 mt-0.5">Coba ubah rentang tanggal filter di atas.</p>
        </div>

        <div v-else>
          <!-- Tampilan Mobile (Card List) -->
          <div class="report-mobile-transactions space-y-3 p-4">
            <article v-for="payment in report.payments.data" :key="`mobile-${payment.id}`" class="rounded-2xl border border-slate-200/80 bg-slate-50/50 p-4 space-y-3">
              <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                  <p class="break-all font-mono text-xs font-bold text-slate-900">{{ payment.invoice_number }}</p>
                  <p class="mt-1 font-semibold text-xs text-slate-700 truncate">{{ payment.tenant_name }}</p>
                  <p class="text-[11px] text-slate-500">{{ payment.property_name }} · Unit {{ payment.unit_number }}</p>
                </div>
                <span class="shrink-0 rounded-full bg-emerald-100/80 px-2.5 py-1 text-[10px] font-bold text-emerald-800">
                  {{ paymentStatusLabel(payment.status) }}
                </span>
              </div>
              <div class="flex items-end justify-between gap-3 border-t border-slate-200/60 pt-3 text-xs">
                <div>
                  <span class="text-slate-400 text-[10px] block uppercase font-semibold">{{ payment.payment_type }}</span>
                  <span class="text-slate-600">{{ formatDate(payment.paid_at) }}</span>
                </div>
                <p class="text-sm font-extrabold text-slate-900">{{ formatCurrency(payment.gross_amount) }}</p>
              </div>
            </article>
          </div>

          <!-- Tampilan Desktop (Tabel Rata & Jelas di Layar Lebar) -->
          <div class="report-desktop-transactions w-full overflow-x-auto">
            <table class="w-full min-w-[900px] text-left text-xs">
              <thead class="bg-slate-50 text-[10px] uppercase tracking-wider text-slate-400 font-bold border-b border-slate-100">
                <tr>
                  <th class="p-4">Tanggal Pembayaran</th>
                  <th class="p-4">No. Invoice</th>
                  <th class="p-4">Nama Penyewa</th>
                  <th class="p-4">Properti / Unit</th>
                  <th class="p-4">Metode Bayar</th>
                  <th class="p-4">Status</th>
                  <th class="p-4 text-right">Nominal (Gross)</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-100 text-slate-700">
                <tr v-for="payment in report.payments.data" :key="payment.id" class="hover:bg-slate-50/80 transition">
                  <td class="whitespace-nowrap p-4 font-medium text-slate-600">{{ formatDate(payment.paid_at) }}</td>
                  <td class="p-4 font-mono font-bold text-blue-600">{{ payment.invoice_number }}</td>
                  <td class="p-4 font-semibold text-slate-900">{{ payment.tenant_name }}</td>
                  <td class="p-4 text-slate-600">{{ payment.property_name }} · <span class="font-medium text-slate-900">Unit {{ payment.unit_number }}</span></td>
                  <td class="p-4 capitalize text-slate-600">{{ payment.payment_type }}</td>
                  <td class="p-4">
                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-3 py-1 text-[10px] font-bold text-emerald-700 border border-emerald-200">
                      <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                      {{ paymentStatusLabel(payment.status) }}
                    </span>
                  </td>
                  <td class="whitespace-nowrap p-4 text-right font-extrabold text-slate-900">{{ formatCurrency(payment.gross_amount) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Pagination Bar -->
        <div v-if="report.payments.last_page > 1" class="flex items-center justify-between border-t border-slate-100 p-4 bg-slate-50/50">
          <span class="text-xs text-slate-500 font-medium">
            Halaman <span class="font-bold text-slate-700">{{ report.payments.current_page }}</span> dari {{ report.payments.last_page }}
          </span>
          <div class="flex items-center gap-2">
            <button
              type="button"
              @click="fetchReport(report.payments.current_page - 1)"
              :disabled="report.payments.current_page <= 1 || loading"
              class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
            >
              <ChevronLeft class="h-4 w-4" /> Sebelumnya
            </button>
            <button
              type="button"
              @click="fetchReport(report.payments.current_page + 1)"
              :disabled="report.payments.current_page >= report.payments.last_page || loading"
              class="inline-flex items-center gap-1 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50 disabled:opacity-40 cursor-pointer"
            >
              Berikutnya <ChevronRight class="h-4 w-4" />
            </button>
          </div>
        </div>
      </section>

      <!-- Catatan Kaki Info -->
      <p class="text-center text-[11px] text-slate-400 pt-2">
        💡 Laporan menggunakan pencatatan berbasis kas (<span class="italic font-medium">Cash Basis</span>) dan hanya merekam transaksi pembayaran sukses. Tagihan yang belum lunas tidak dihitung sebagai pemasukan.
      </p>
    </template>

  </div>
</template>

<style scoped>
.report-mobile-transactions {
  display: block;
}

.report-desktop-transactions {
  display: none;
}

@media (min-width: 768px) {
  .report-mobile-transactions {
    display: none;
  }

  .report-desktop-transactions {
    display: block;
  }
}
</style>
