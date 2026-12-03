<script setup>
import { computed, ref, onMounted } from 'vue';
import api from '../../api/axios';
import { Receipt, CheckCircle, CreditCard, AlertCircle, AlertTriangle, Clock, FileText, X } from 'lucide-vue-next';
import { formatIndonesianDate, getCalendarDayDifference, getIndonesiaDateString } from '../../utils/date';
import { loadMidtransSnap } from '../../utils/midtrans';
import { showToast, showAlert } from '../../utils/swal';

const invoices = ref([]);
const loading = ref(true);
const loadingMore = ref(false);
const loadError = ref('');
const hasMore = ref(false);
const nextPage = ref(1);
const processingInvoiceId = ref(null);
const selectedInvoice = ref(null);

const invoiceSummary = computed(() => {
  const unpaid = invoices.value.filter((invoice) => invoice.status === 'UNPAID');
  const paid = invoices.value.filter((invoice) => ['PAID', 'COMPLETE'].includes(invoice.status));
  const overdue = invoices.value.filter((invoice) => (
    invoice.status === 'EXPIRED'
    || (invoice.status === 'UNPAID' && getCalendarDayDifference(getIndonesiaDateString(), invoice.due_date) < 0)
  ));
  const dueSoon = unpaid.filter((invoice) => {
    const daysUntilDue = getCalendarDayDifference(getIndonesiaDateString(), invoice.due_date);
    return daysUntilDue !== null && daysUntilDue >= 0 && daysUntilDue <= 7;
  });
  const amountDue = unpaid.reduce(
    (total, invoice) => total + Number(invoice.amount || 0) + Number(invoice.penalty_amount || 0),
    0
  );

  return {
    unpaid: unpaid.length,
    paid: paid.length,
    overdue: overdue.length,
    dueSoon: dueSoon.length,
    amountDue,
  };
});

const getDueState = (invoice) => {
  if (invoice.status === 'EXPIRED') {
    return {
      label: 'Jatuh tempo terlewat',
      class: 'bg-rose-50 text-rose-700 border-rose-200',
      icon: AlertTriangle,
    };
  }

  if (invoice.status !== 'UNPAID') {
    return null;
  }

  const daysUntilDue = getCalendarDayDifference(getIndonesiaDateString(), invoice.due_date);
  if (daysUntilDue === null) {
    return null;
  }
  if (daysUntilDue < 0) {
    return {
      label: `Terlambat ${Math.abs(daysUntilDue)} hari`,
      class: 'bg-rose-50 text-rose-700 border-rose-200',
      icon: AlertTriangle,
    };
  }
  if (daysUntilDue <= 7) {
    return {
      label: daysUntilDue === 0 ? 'Jatuh tempo hari ini' : `Jatuh tempo ${daysUntilDue} hari lagi`,
      class: 'bg-amber-50 text-amber-700 border-amber-200',
      icon: Clock,
    };
  }

  return null;
};

const getInvoiceTotal = (invoice) => Number(invoice.amount || 0) + Number(invoice.penalty_amount || 0);

const formatCurrency = (amount) => `Rp ${Number(amount || 0).toLocaleString('id-ID')}`;

const getStatusLabel = (status) => (status === 'PAID' ? 'LUNAS (PAID)' : status);

const fetchInvoices = async (append = false) => {
  if (append) {
    loadingMore.value = true;
  } else {
    loading.value = true;
    loadError.value = '';
  }

  try {
    const { data } = await api.get('/tenant/invoices', {
      params: { page: append ? nextPage.value : 1 },
    });
    const page = data.data;
    invoices.value = append ? [...invoices.value, ...page.data] : page.data;
    hasMore.value = page.current_page < page.last_page;
    nextPage.value = page.current_page + 1;
  } catch (error) {
    console.error('Gagal memuat tagihan penyewa:', error);
    loadError.value = error.response?.data?.message || 'Tagihan gagal dimuat. Periksa koneksi lalu coba lagi.';
  } finally {
    loading.value = false;
    loadingMore.value = false;
  }
};

const confirmPaymentStatus = async (invoiceId) => {
  for (let attempt = 0; attempt < 5; attempt += 1) {
    try {
      const { data } = await api.post(`/invoices/${invoiceId}/sync-payment`);
      if (data.invoice_status === 'PAID') {
        await fetchInvoices();
        return true;
      }
    } catch (error) {
      console.error('Gagal memverifikasi status pembayaran:', error);
    }

    if (attempt < 4) {
      await new Promise((resolve) => setTimeout(resolve, 1500));
    }
  }

  await fetchInvoices();
  return false;
};

// Fungsi untuk memicu pembayaran Midtrans Snap
const payInvoice = async (invoiceId) => {
  processingInvoiceId.value = invoiceId;
  try {
    showToast('info', 'Menyiapkan pembayaran...');

    // 1. Minta Snap Token ke Backend
    const { data } = await api.post(`/invoices/${invoiceId}/snap-token`);
    const { snap_token: snapToken, client_key: clientKey, is_production: isProduction } = data;

    if (!snapToken) {
      throw new Error('Snap Token tidak ditemukan.');
    }

    const snap = await loadMidtransSnap({ clientKey, isProduction });

    snap.pay(snapToken, {
      onSuccess: async function () {
        const isConfirmed = await confirmPaymentStatus(invoiceId);
        if (isConfirmed) {
          showToast('success', 'Pembayaran berhasil dan status tagihan telah diperbarui.');
        } else {
          showAlert(
            'warning',
            'Pembayaran sedang diverifikasi',
            'Midtrans menerima pembayaran, tetapi status belum dapat dikonfirmasi. Silakan muat ulang beberapa saat lagi.'
          );
        }
      },
      onPending: async function () {
        await api.post(`/invoices/${invoiceId}/sync-payment`).catch((error) => {
          console.error('Gagal menyinkronkan transaksi pending:', error);
        });
        showToast('warning', 'Menunggu pembayaran Anda...');
        fetchInvoices();
      },
      onError: function (result) {
        showAlert('error', 'Pembayaran Gagal', 'Terjadi kesalahan pada transaksi.');
      },
      onClose: function () {
        // User menutup popup tanpa menyelesaikan pembayaran
        fetchInvoices();
      }
    });

  } catch (error) {
    console.error('Gagal memproses pembayaran:', error);
    showAlert('error', 'Gagal!', error.response?.data?.message || error.message || 'Gagal membuka sistem pembayaran.');
  } finally {
    processingInvoiceId.value = null;
  }
};

const getStatusBadge = (status) => {
  switch (status) {
    case 'PAID':
      return 'bg-emerald-100 text-emerald-800 border-emerald-300';
    case 'UNPAID':
      return 'bg-rose-100 text-rose-800 border-rose-300';
    case 'EXPIRED':
      return 'bg-slate-100 text-slate-700 border-slate-300';
    case 'COMPLETE':
      return 'bg-blue-600 text-white border-slate-300';
    case 'CANCELLED':
      return 'bg-slate-100 text-slate-700 border-slate-300';
    default:
      return 'bg-amber-100 text-amber-800 border-amber-300';
  }
};

onMounted(() => {
  fetchInvoices();
});
</script>

<template>
  <div class="w-full space-y-6">
    <!-- Header -->
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
      <div>
        <h1 class="text-xl font-bold text-slate-800 flex items-center gap-2">
          <Receipt class="w-6 h-6 text-blue-600" /> Tagihan & Pembayaran Sewa
        </h1>
        <p class="text-xs text-slate-500 mt-0.5">Daftar seluruh tagihan sewa unit kamar Anda beserta status pembayarannya.</p>
      </div>
    </div>

    <section class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
      <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <p class="text-xs font-semibold text-slate-500">Belum lunas</p>
        <p class="mt-2 text-xl font-bold text-rose-600">{{ invoiceSummary.unpaid }}</p>
        <p class="mt-1 text-[11px] text-slate-500">Total {{ formatCurrency(invoiceSummary.amountDue) }}</p>
      </article>
      <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <p class="text-xs font-semibold text-slate-500">Sudah dibayar / selesai</p>
        <p class="mt-2 text-xl font-bold text-emerald-600">{{ invoiceSummary.paid }}</p>
        <p class="mt-1 text-[11px] text-slate-500">Tagihan berstatus lunas atau selesai</p>
      </article>
      <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
        <p class="text-xs font-semibold text-slate-500">Jatuh tempo terlewat</p>
        <p class="mt-2 text-xl font-bold text-amber-600">{{ invoiceSummary.overdue }}</p>
        <p class="mt-1 text-[11px] text-slate-500">Termasuk tagihan expired</p>
      </article>
      <article class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:col-span-2 xl:col-span-1">
        <p class="text-xs font-semibold text-slate-500">Jatuh tempo dalam 7 hari</p>
        <p class="mt-2 text-xl font-bold text-amber-600">{{ invoiceSummary.dueSoon }}</p>
        <p class="mt-1 text-[11px] text-slate-500">Tagihan belum lunas yang mendekati tenggat.</p>
      </article>
    </section>

    <!-- Tabel Tagihan -->
    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6">
      <div class="mb-4">
        <h2 class="text-sm font-bold text-slate-800">Daftar Tagihan</h2>
        <p class="mt-1 text-[11px] text-slate-500">Ringkasan dihitung dari tagihan yang sudah dimuat di halaman.</p>
      </div>

      <div class="space-y-3 md:hidden">
        <div v-if="loading" class="py-8 text-center text-xs text-slate-400">Memuat data tagihan...</div>
        <div v-else-if="loadError && !invoices.length" class="space-y-3 py-8 text-center">
          <AlertCircle class="mx-auto h-10 w-10 text-rose-500" />
          <p class="text-sm text-rose-700">{{ loadError }}</p>
          <button @click="fetchInvoices()" class="rounded-lg bg-blue-600 px-4 py-2 text-xs font-semibold text-white">
            Coba Lagi
          </button>
        </div>
        <p v-else-if="invoices.length === 0" class="py-8 text-center text-xs text-slate-400">Tidak ada tagihan ditemukan.</p>

        <article
          v-for="inv in invoices"
          :key="`mobile-${inv.id}`"
          class="space-y-3 rounded-xl border border-slate-200 bg-white p-4"
        >
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <p class="break-all font-mono text-xs font-bold text-slate-800">{{ inv.invoice_number }}</p>
              <p class="mt-1 truncate text-xs font-semibold text-slate-700">{{ inv.lease?.unit?.property?.name }}</p>
              <p class="text-[11px] text-slate-500">Unit No. {{ inv.lease?.unit?.unit_number }}</p>
            </div>
            <span :class="['shrink-0 rounded-full border px-2.5 py-1 text-[10px] font-bold', getStatusBadge(inv.status)]">
              {{ getStatusLabel(inv.status) }}
            </span>
          </div>

          <div class="flex flex-wrap items-end justify-between gap-2 border-t border-slate-100 pt-3">
            <div>
              <p class="text-[10px] text-slate-500">Jumlah tagihan</p>
              <p class="mt-0.5 text-sm font-bold text-slate-900">{{ formatCurrency(getInvoiceTotal(inv)) }}</p>
            </div>
            <div class="text-right">
              <p class="text-[10px] text-slate-500">Jatuh tempo</p>
              <p class="mt-0.5 text-xs font-semibold text-slate-700">{{ formatIndonesianDate(inv.due_date) }}</p>
            </div>
          </div>

          <p
            v-if="getDueState(inv)"
            :class="['flex items-center gap-1.5 rounded-lg border px-2.5 py-2 text-[11px] font-semibold', getDueState(inv).class]"
          >
            <component :is="getDueState(inv).icon" class="h-4 w-4 shrink-0" />
            {{ getDueState(inv).label }}
          </p>

          <div class="grid grid-cols-2 gap-2">
            <button
              type="button"
              @click="selectedInvoice = inv"
              class="inline-flex items-center justify-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-xs font-semibold text-slate-700 transition hover:bg-slate-50"
            >
              <FileText class="h-4 w-4" /> Detail
            </button>
            <button
              v-if="inv.status === 'UNPAID'"
              type="button"
              @click="payInvoice(inv.id)"
              :disabled="processingInvoiceId === inv.id"
              class="inline-flex items-center justify-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white transition hover:bg-emerald-700 disabled:opacity-50"
            >
              <CreditCard class="h-4 w-4" />
              {{ processingInvoiceId === inv.id ? 'Menyiapkan...' : 'Bayar' }}
            </button>
            <span v-else class="flex items-center justify-center gap-1.5 rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-400">-</span>
          </div>
        </article>
      </div>

      <div class="overflow-x-auto">
        <table class="hidden w-full min-w-[760px] border-collapse text-left md:table">
          <thead>
            <tr class="bg-slate-50 border-b border-slate-200 text-slate-400 uppercase text-[10px] tracking-wider font-bold">
              <th class="p-3">No. Invoice</th>
              <th class="p-3">Properti / Unit</th>
              <th class="p-3">Jumlah Tagihan</th>
              <th class="p-3">Jatuh Tempo</th>
              <th class="p-3">Status</th>
              <th class="p-3 text-center">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
            <tr v-if="loading">
              <td colspan="6" class="p-8 text-center text-slate-400">Memuat data tagihan...</td>
            </tr>
            <tr v-else-if="loadError && !invoices.length">
              <td colspan="6" class="p-8 text-center">
                <div class="space-y-3">
                  <AlertCircle class="w-10 h-10 text-rose-500 mx-auto" />
                  <p class="text-sm text-rose-700">{{ loadError }}</p>
                  <button @click="fetchInvoices()" class="px-4 py-2 bg-blue-600 text-white rounded-lg text-xs font-semibold">
                    Coba Lagi
                  </button>
                </div>
              </td>
            </tr>
            <tr v-else-if="invoices.length === 0">
              <td colspan="6" class="p-8 text-center text-slate-400">Tidak ada tagihan ditemukan.</td>
            </tr>
            <tr v-for="inv in invoices" :key="inv.id" class="hover:bg-slate-50/50 transition">
              <td class="p-3 font-mono font-bold text-slate-800">{{ inv.invoice_number }}</td>
              <td class="p-3">
                <div class="font-semibold text-slate-900">{{ inv.lease?.unit?.property?.name }}</div>
                <div class="text-[10px] text-slate-500">Unit No. {{ inv.lease?.unit?.unit_number }}</div>
              </td>
              <td class="p-3 font-bold text-slate-900">
                Rp {{ Number(Number(inv.amount || 0) + Number(inv.penalty_amount || 0)).toLocaleString('id-ID') }}
              </td>
              <td class="p-3 text-slate-600">
                <div>{{ formatIndonesianDate(inv.due_date) }}</div>
                <div
                  v-if="getDueState(inv)"
                  :class="['mt-1 inline-flex items-center gap-1 rounded-full border px-2 py-1 text-[10px] font-semibold', getDueState(inv).class]"
                >
                  <component :is="getDueState(inv).icon" class="h-3 w-3" />
                  {{ getDueState(inv).label }}
                </div>
              </td>
              <td class="p-3">
                <span :class="['px-2.5 py-1 rounded-full text-[10px] font-bold border inline-block', getStatusBadge(inv.status)]">
                  {{ inv.status === 'PAID' ? 'LUNAS (PAID)' : inv.status }}
                </span>
              </td>
              <td class="p-3 text-center">
                <div class="flex items-center justify-center gap-2">
                  <button
                    type="button"
                    @click="selectedInvoice = inv"
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-300 px-2.5 py-1.5 text-[11px] font-semibold text-slate-700 transition hover:bg-slate-50"
                  >
                    <FileText class="h-3.5 w-3.5" /> Detail
                  </button>
                  <!-- Tombol Bayar Sekarang (Khusus UNPAID) -->
                  <button
                    v-if="inv.status === 'UNPAID'"
                    @click="payInvoice(inv.id)"
                    :disabled="processingInvoiceId === inv.id"
                    class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-xs rounded-lg shadow-sm transition flex items-center gap-1 cursor-pointer disabled:opacity-50"
                  >
                    <CreditCard class="w-3.5 h-3.5" />
                    {{ processingInvoiceId === inv.id ? 'Menyiapkan...' : 'Bayar Sekarang' }}
                  </button>

                  <!-- Status Lunas / Lainnya -->
                  <span v-else-if="inv.status === 'PAID'" class="text-emerald-600 font-bold text-[11px] flex items-center gap-1">
                    <CheckCircle class="w-4 h-4" /> Selesai
                  </span>
                  <span v-else class="text-slate-400 text-[11px]">-</span>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="loadError && invoices.length" class="pt-4 text-center space-y-2">
        <p class="text-xs text-rose-700">{{ loadError }}</p>
        <button @click="fetchInvoices(true)" class="text-xs font-semibold text-blue-700 underline">
          Coba muat lagi
        </button>
      </div>
      <div v-if="hasMore" class="pt-4 text-center">
        <button
          @click="fetchInvoices(true)"
          :disabled="loadingMore"
          class="px-4 py-2 border border-slate-300 rounded-lg text-xs font-semibold text-slate-700 disabled:opacity-50"
        >
          {{ loadingMore ? 'Memuat...' : 'Muat Tagihan Sebelumnya' }}
        </button>
      </div>
    </div>

    <div
      v-if="selectedInvoice"
      class="fixed inset-0 z-[60] flex items-end justify-center bg-slate-950/50 p-0 backdrop-blur-sm sm:items-center sm:p-4"
      @click.self="selectedInvoice = null"
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-labelledby="invoice-detail-title"
        class="max-h-[90vh] w-full overflow-y-auto rounded-t-2xl bg-white p-5 shadow-2xl sm:max-w-lg sm:rounded-2xl sm:p-6"
      >
        <div class="mb-5 flex items-start justify-between gap-4">
          <div>
            <h2 id="invoice-detail-title" class="text-base font-bold text-slate-800">Detail Tagihan</h2>
            <p class="mt-1 break-all font-mono text-xs text-slate-500">{{ selectedInvoice.invoice_number }}</p>
          </div>
          <button
            type="button"
            @click="selectedInvoice = null"
            aria-label="Tutup detail tagihan"
            class="rounded-lg p-2 text-slate-500 transition hover:bg-slate-100 hover:text-slate-800"
          >
            <X class="h-5 w-5" />
          </button>
        </div>

        <dl class="space-y-3 text-xs">
          <div class="flex justify-between gap-4">
            <dt class="text-slate-500">Properti</dt>
            <dd class="text-right font-semibold text-slate-800">{{ selectedInvoice.lease?.unit?.property?.name || '-' }}</dd>
          </div>
          <div class="flex justify-between gap-4">
            <dt class="text-slate-500">Unit</dt>
            <dd class="text-right font-semibold text-slate-800">{{ selectedInvoice.lease?.unit?.unit_number || '-' }}</dd>
          </div>
          <div class="flex justify-between gap-4">
            <dt class="text-slate-500">Periode sewa</dt>
            <dd class="text-right font-semibold text-slate-800">
              {{ formatIndonesianDate(selectedInvoice.lease?.start_date) }} s/d {{ formatIndonesianDate(selectedInvoice.lease?.end_date) }}
            </dd>
          </div>
          <div class="flex justify-between gap-4">
            <dt class="text-slate-500">Jatuh tempo</dt>
            <dd class="text-right font-semibold text-slate-800">{{ formatIndonesianDate(selectedInvoice.due_date) }}</dd>
          </div>
          <div class="flex justify-between gap-4">
            <dt class="text-slate-500">Status</dt>
            <dd>
              <span :class="['rounded-full border px-2.5 py-1 text-[10px] font-bold', getStatusBadge(selectedInvoice.status)]">
                {{ getStatusLabel(selectedInvoice.status) }}
              </span>
            </dd>
          </div>
          <div class="border-t border-slate-200 pt-3">
            <div class="flex justify-between gap-4">
              <dt class="text-slate-500">Jumlah tagihan</dt>
              <dd class="font-semibold text-slate-800">{{ formatCurrency(selectedInvoice.amount) }}</dd>
            </div>
            <div v-if="Number(selectedInvoice.penalty_amount || 0) > 0" class="mt-2 flex justify-between gap-4">
              <dt class="text-slate-500">Denda</dt>
              <dd class="font-semibold text-rose-700">{{ formatCurrency(selectedInvoice.penalty_amount) }}</dd>
            </div>
            <div class="mt-3 flex justify-between gap-4 border-t border-slate-100 pt-3 text-sm">
              <dt class="font-bold text-slate-700">Total</dt>
              <dd class="font-bold text-slate-900">{{ formatCurrency(getInvoiceTotal(selectedInvoice)) }}</dd>
            </div>
          </div>
        </dl>

        <button
          v-if="selectedInvoice.status === 'UNPAID'"
          type="button"
          @click="payInvoice(selectedInvoice.id)"
          :disabled="processingInvoiceId === selectedInvoice.id"
          class="mt-5 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-xs font-bold text-white transition hover:bg-emerald-700 disabled:opacity-50"
        >
          <CreditCard class="h-4 w-4" />
          {{ processingInvoiceId === selectedInvoice.id ? 'Menyiapkan pembayaran...' : 'Bayar Sekarang' }}
        </button>
      </section>
    </div>
  </div>
</template>
